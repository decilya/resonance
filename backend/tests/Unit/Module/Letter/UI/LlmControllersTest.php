<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\UI;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiFilterResponseInvalidException;
use App\Module\Filter\Application\AiFilterUnavailableException;
use App\Module\Filter\Application\AiVacancyFilterInterface;
use App\Module\Filter\Application\TestAiFilterHandler;
use App\Module\Filter\UI\Http\AiFilterTestController;
use App\Module\Letter\Application\ActiveResume;
use App\Module\Letter\Application\ListLlmProvidersQueryHandler;
use App\Module\Letter\Application\LlmProviderInterface;
use App\Module\Letter\Application\LlmSpendLimitReachedException;
use App\Module\Letter\Application\TestLetterHandler;
use App\Module\Letter\Domain\LetterValidator;
use App\Module\Letter\Domain\PromptBuilder;
use App\Module\Letter\UI\Http\LlmController;
use App\Shared\UI\Http\VacancyIdPayload;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Validator\Validation;
use Tests\Support\FakeAiVacancyFilter;
use Tests\Support\FakeLlmProvider;
use Tests\Support\FixedOwner;
use Tests\Support\InMemoryActiveResumeProvider;
use Tests\Support\InMemoryCircuitBreaker;
use Tests\Support\InMemoryFilterSettingsRepository;
use Tests\Support\InMemoryLetterSettingsRepository;
use Tests\Support\ThrowingAiVacancyFilter;
use Tests\Support\ThrowingLlmProvider;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\InMemoryVacancyRepository;

/**
 * Тесты API моделей: источники, пробное письмо и пробная оценка, перевод сбоев в ответы, проверка тела запроса.
 */
final class LlmControllersTest extends TestCase
{
    private const GOOD_LETTER = 'Пять лет пишу на PHP и Symfony. Делал высоконагруженные API с PostgreSQL и Kafka. Ваш стек совпадает с моим опытом.';

    private InMemoryVacancyRepository $vacancies;

    private string $vacancyId;

    /**
     * Кладёт вакансию в хранилище.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->vacancies = new InMemoryVacancyRepository();
        $vacancy = VacancyFactory::create(hhVacancyId: 'ctl-1');
        $this->vacancies->insertIfNew($vacancy);
        $this->vacancyId = $vacancy->id;
    }

    /**
     * Источники показываются с платностью и состоянием предохранителя.
     *
     * @return void
     */
    public function testProvidersResponse(): void
    {
        $breaker = new InMemoryCircuitBreaker();
        $breaker->openServices = ['deepseek'];
        $controller = new LlmController(
            new FixedOwner(),
            new ListLlmProvidersQueryHandler(new FakeLlmProvider('ollama', ['x']), [new FakeLlmProvider('deepseek', ['x'])], $breaker),
            $this->letterHandler(new FakeLlmProvider('ollama', [self::GOOD_LETTER])),
        );

        self::assertSame(
            ['items' => [['name' => 'ollama', 'isPaid' => false, 'circuitOpen' => false], ['name' => 'deepseek', 'isPaid' => true, 'circuitOpen' => true]]],
            $this->decode($controller->providers()),
        );
    }

    /**
     * Пробное письмо: тело ответа и перевод сбоев (нет вакансии, нет резюме, предел расходов, модель недоступна).
     *
     * @return void
     */
    public function testTestLetterResponsesAndErrors(): void
    {
        $payload = new VacancyIdPayload($this->vacancyId);

        $ok = $this->llmController($this->letterHandler(new FakeLlmProvider('ollama', [self::GOOD_LETTER])))->testLetter($payload);
        self::assertSame(['letterText' => self::GOOD_LETTER, 'provider' => 'ollama', 'tokensUsed' => 100, 'violations' => [], 'valid' => true], $this->decode($ok));

        self::assertSame('not_found', $this->errorCode($this->llmController($this->letterHandler(new FakeLlmProvider('ollama', ['x'])))->testLetter(new VacancyIdPayload('018f0000-0000-7000-8000-00000000dead'))));
        self::assertSame('no_active_resume', $this->errorCode($this->llmController($this->letterHandler(new FakeLlmProvider('ollama', ['x']), resume: null))->testLetter($payload)));
        self::assertSame('llm_spend_limit', $this->errorCode($this->llmController($this->letterHandler(new ThrowingLlmProvider(new LlmSpendLimitReachedException('предел'))))->testLetter($payload)));
        self::assertSame('llm_unavailable', $this->errorCode($this->llmController($this->letterHandler(new FakeLlmProvider('ollama', ['x'], available: false)))->testLetter($payload)));
    }

    /**
     * Пробная оценка: решение модели и перевод сбоев (нет вакансии, модель недоступна, неверная форма ответа).
     *
     * @return void
     */
    public function testTestFilterResponsesAndErrors(): void
    {
        $payload = new VacancyIdPayload($this->vacancyId);
        $controller = fn (AiVacancyFilterInterface $model): AiFilterTestController => new AiFilterTestController(new FixedOwner(), new TestAiFilterHandler($model, $this->vacancies, new InMemoryFilterSettingsRepository()));

        self::assertSame(['match' => true, 'score' => 80, 'reason' => 'подходит'], $this->decode($controller(new FakeAiVacancyFilter(new AiDecision(true, 80, 'подходит')))->testFilter($payload)));
        self::assertSame('not_found', $this->errorCode($controller(new FakeAiVacancyFilter(new AiDecision(true, 1, 'x')))->testFilter(new VacancyIdPayload('018f0000-0000-7000-8000-00000000dead'))));
        $unavailable = $controller(new ThrowingAiVacancyFilter(new AiFilterUnavailableException('таймаут')))->testFilter($payload);
        self::assertSame(503, $unavailable->getStatusCode());
        $invalid = $controller(new ThrowingAiVacancyFilter(new AiFilterResponseInvalidException('не JSON')))->testFilter($payload);
        self::assertSame(502, $invalid->getStatusCode());
        self::assertSame('llm_invalid_response', $this->errorCode($invalid));
    }

    /**
     * Номер вакансии должен быть UUID.
     *
     * @return void
     */
    public function testPayloadValidation(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(0, $validator->validate(new VacancyIdPayload('018f0000-0000-7000-8000-00000000aaaa')));
        self::assertGreaterThan(0, count($validator->validate(new VacancyIdPayload('не-uuid'))));
        self::assertGreaterThan(0, count($validator->validate(new VacancyIdPayload(''))));
    }

    /**
     * Собирает обработчик пробного письма над хранилищами теста.
     *
     * @param LlmProviderInterface $model Источник модели
     * @param ActiveResume|null $resume Активное резюме; null — резюме нет
     * @return TestLetterHandler Обработчик
     */
    private function letterHandler(LlmProviderInterface $model, ?ActiveResume $resume = new ActiveResume('r-1', 'Пять лет PHP')): TestLetterHandler
    {
        return new TestLetterHandler($model, new PromptBuilder(), new LetterValidator(), $this->vacancies, new InMemoryLetterSettingsRepository(), new InMemoryActiveResumeProvider($resume));
    }

    /**
     * Собирает контроллер с заданным обработчиком пробного письма.
     *
     * @param TestLetterHandler $handler Обработчик
     * @return LlmController Контроллер
     */
    private function llmController(TestLetterHandler $handler): LlmController
    {
        return new LlmController(new FixedOwner(), new ListLlmProvidersQueryHandler(new FakeLlmProvider('ollama', ['x']), [], new InMemoryCircuitBreaker()), $handler);
    }

    /**
     * Разбирает JSON-ответ.
     *
     * @param JsonResponse $response Ответ
     * @return array<string, mixed> Тело ответа
     */
    private function decode(JsonResponse $response): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }

    /**
     * Код ошибки из ответа единой формы.
     *
     * @param JsonResponse $response Ответ с ошибкой
     * @return string Код ошибки
     */
    private function errorCode(JsonResponse $response): string
    {
        $error = $this->decode($response)['error'] ?? null;
        self::assertIsArray($error);
        self::assertIsString($error['code'] ?? null);

        return $error['code'];
    }
}
