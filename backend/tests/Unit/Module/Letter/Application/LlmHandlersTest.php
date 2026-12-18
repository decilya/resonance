<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\Application;

use App\Module\Letter\Application\ActiveResume;
use App\Module\Letter\Application\ListLlmProvidersQueryHandler;
use App\Module\Letter\Application\NoActiveResumeException;
use App\Module\Letter\Application\TestLetterHandler;
use App\Module\Letter\Domain\LetterValidator;
use App\Module\Letter\Domain\PromptBuilder;
use App\Module\Vacancy\Domain\Vacancy;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeLlmProvider;
use Tests\Support\InMemoryActiveResumeProvider;
use Tests\Support\InMemoryCircuitBreaker;
use Tests\Support\InMemoryLetterSettingsRepository;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\InMemoryVacancyRepository;

/**
 * Тесты показа источников моделей и пробного письма: состояние предохранителей, замечания проверки без повторов,
 * отсутствие вакансии и резюме.
 */
final class LlmHandlersTest extends TestCase
{
    private const string GOOD_LETTER = 'Пять лет пишу на PHP и Symfony. Делал высоконагруженные API с PostgreSQL и Kafka. Ваш стек совпадает с моим опытом.';

    private const string BAD_LETTER = 'Пять лет пишу на PHP и Symfony. Делал высоконагруженные API с PostgreSQL и Kafka. Буду рад обсудить детали. С уважением.';

    private const string USER = 'owner-1';

    /**
     * Источники перечислены в порядке обращения (локальный, затем платные) с признаком платности и состоянием предохранителя.
     *
     * @return void
     */
    public function testProvidersShowOrderPaidFlagAndBreakerState(): void
    {
        $breaker = new InMemoryCircuitBreaker();
        $breaker->openServices = ['deepseek'];
        $handler = new ListLlmProvidersQueryHandler(new FakeLlmProvider('ollama', ['x']), [new FakeLlmProvider('deepseek', ['x'])], $breaker);

        $statuses = $handler->listProviders();

        self::assertSame(['ollama', 'deepseek'], array_map(static fn ($status): string => $status->name, $statuses));
        self::assertSame([false, true], array_map(static fn ($status): bool => $status->isPaid, $statuses));
        self::assertSame([false, true], array_map(static fn ($status): bool => $status->circuitOpen, $statuses));
    }

    /**
     * Хорошее письмо — без замечаний; плохое возвращается как есть, с замечаниями и без повторных попыток.
     *
     * @return void
     */
    public function testLetterIsShownWithViolationsWithoutRetries(): void
    {
        $good = new FakeLlmProvider('ollama', [self::GOOD_LETTER]);
        $bad = new FakeLlmProvider('ollama', [self::BAD_LETTER]);
        $vacancy = $this->vacancy();

        $goodResult = $this->handler($good, $vacancy)->testLetter(self::USER, $vacancy->id);
        $badResult = $this->handler($bad, $vacancy)->testLetter(self::USER, $vacancy->id);

        self::assertSame([], $goodResult->violations);
        self::assertSame('ollama', $goodResult->providerName);
        self::assertNotSame([], $badResult->violations);
        self::assertCount(1, $bad->receivedRequests, 'пробное письмо делает ровно одну попытку');
    }

    /**
     * Нет вакансии или нет резюме — исключения; модель в этих случаях не вызывается.
     *
     * @return void
     */
    public function testMissingVacancyOrResumeFailsBeforeCallingModel(): void
    {
        $model = new FakeLlmProvider('ollama', [self::GOOD_LETTER]);
        $vacancy = $this->vacancy();

        try {
            $this->handler($model, $vacancy)->testLetter(self::USER, '018f0000-0000-7000-8000-00000000dead');
            self::fail('Ожидалось исключение «вакансии нет»');
        } catch (OutOfBoundsException) {
            self::assertSame([], $model->receivedRequests);
        }

        $this->expectException(NoActiveResumeException::class);
        $this->handler($model, $vacancy, resume: null)->testLetter(self::USER, $vacancy->id);
    }

    /**
     * Вакансия для проб.
     *
     * @return Vacancy Вакансия
     */
    private function vacancy(): Vacancy
    {
        return VacancyFactory::create(hhVacancyId: 'llm-1');
    }

    /**
     * Собирает обработчик пробного письма.
     *
     * @param FakeLlmProvider $model Источник модели
     * @param Vacancy $vacancy Вакансия, которая лежит в хранилище
     * @param ActiveResume|null $resume Активное резюме; null — резюме нет
     * @return TestLetterHandler Обработчик
     */
    private function handler(FakeLlmProvider $model, Vacancy $vacancy, ?ActiveResume $resume = new ActiveResume('r-1', 'Пять лет PHP')): TestLetterHandler
    {
        $vacancies = new InMemoryVacancyRepository();
        $vacancies->insertIfNew($vacancy);

        return new TestLetterHandler($model, new PromptBuilder(), new LetterValidator(), $vacancies, new InMemoryLetterSettingsRepository(), new InMemoryActiveResumeProvider($resume));
    }
}
