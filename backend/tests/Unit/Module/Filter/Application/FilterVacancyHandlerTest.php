<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\Application;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\FilterVacancyCommand;
use App\Module\Filter\Application\FilterVacancyHandler;
use App\Module\Filter\Domain\Rules\CityRule;
use App\Module\Filter\Domain\Rules\StopWordRule;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAiVacancyFilter;
use Tests\Support\FilterSettingsFactory;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryVacancyEvaluationRepository;
use Tests\Support\RecordingOutboxRecorder;
use Tests\Support\VacancyFactory;

/**
 * Тесты обработчика отбора вакансии (TZ 7.4, 8.4, 8.5).
 *
 * Правила — настоящие, оценка моделью — заглушка со счётчиком вызовов,
 * хранилище — память, события — записывающий.
 */
final class FilterVacancyHandlerTest extends TestCase
{
    private const string USER_ID = '018f0000-0000-7000-8000-00000000aaaa';

    private InMemoryVacancyEvaluationRepository $evaluations;

    private RecordingOutboxRecorder $outbox;

    /**
     * Готовит хранилище и записывающего событий.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->evaluations = new InMemoryVacancyEvaluationRepository();
        $this->outbox = new RecordingOutboxRecorder();
    }

    /**
     * Вакансия со стоп-словом отсеивается жёстким правилом: причина «hard:stop_word»,
     * модель не вызывается ни разу, записано ровно одно событие.
     *
     * @return void
     */
    public function testHardRuleRejectsWithoutCallingModel(): void
    {
        $model = new FakeAiVacancyFilter(new AiDecision(true, 90, 'подходит'));
        $handler = $this->createHandler([new StopWordRule()], $model);

        $result = $handler->filterVacancy(new FilterVacancyCommand(
            VacancyFactory::create(description: 'Работа в стартапе'),
            FilterSettingsFactory::create(stopWords: ['стартапе'], aiFilterEnabled: true),
            self::USER_ID,
        ));

        self::assertFalse($result->passed);
        self::assertSame('hard:stop_word', $result->stage);
        self::assertStringContainsString('стартапе', $result->reason);
        self::assertSame(0, $model->callCount);
        self::assertCount(1, $this->outbox->events);
        self::assertSame('vacancy.filtered', $this->outbox->events[0]->topic);
        self::assertFalse($this->outbox->events[0]->payload['passed']);
    }

    /**
     * Первое сработавшее правило останавливает проверку: следующие не вызываются.
     *
     * @return void
     */
    public function testFirstRejectingRuleStopsChecking(): void
    {
        $handler = $this->createHandler([new CityRule(), new StopWordRule()], new FakeAiVacancyFilter(new AiDecision(true, 1, 'x')));

        $result = $handler->filterVacancy(new FilterVacancyCommand(
            VacancyFactory::create(city: 'Омск', description: 'стартап'),
            FilterSettingsFactory::create(cities: ['Москва'], stopWords: ['стартап']),
            self::USER_ID,
        ));

        self::assertSame('hard:city', $result->stage);
    }

    /**
     * Модель выключена в настройках — вакансия, прошедшая правила, проходит без обращения к модели.
     *
     * @return void
     */
    public function testAiDisabledPassesWithoutCallingModel(): void
    {
        $model = new FakeAiVacancyFilter(new AiDecision(false, 0, 'не должна вызываться'));
        $handler = $this->createHandler([new StopWordRule()], $model);

        $result = $handler->filterVacancy(new FilterVacancyCommand(
            VacancyFactory::create(),
            FilterSettingsFactory::create(aiFilterEnabled: false),
            self::USER_ID,
        ));

        self::assertTrue($result->passed);
        self::assertSame('passed', $result->stage);
        self::assertNull($result->aiScore);
        self::assertSame(0, $model->callCount);
        self::assertTrue($this->outbox->events[0]->payload['passed']);
    }

    /**
     * Модель одобрила вакансию — проходит с оценкой и причиной от модели.
     *
     * @return void
     */
    public function testModelApprovalPasses(): void
    {
        $model = new FakeAiVacancyFilter(new AiDecision(true, 88, 'совпадает стек'));
        $handler = $this->createHandler([], $model);

        $result = $handler->filterVacancy(new FilterVacancyCommand(
            VacancyFactory::create(),
            FilterSettingsFactory::create(aiFilterEnabled: true, aiFilterPrompt: 'Ищу PHP'),
            self::USER_ID,
        ));

        self::assertTrue($result->passed);
        self::assertSame(88, $result->aiScore);
        self::assertSame('совпадает стек', $result->reason);
        self::assertSame(1, $model->callCount);
    }

    /**
     * Модель отклонила вакансию — отсев на этапе «ai_filter» с причиной модели.
     *
     * @return void
     */
    public function testModelRejectionRejects(): void
    {
        $model = new FakeAiVacancyFilter(new AiDecision(false, 12, 'другой стек'));
        $handler = $this->createHandler([], $model);

        $result = $handler->filterVacancy(new FilterVacancyCommand(
            VacancyFactory::create(),
            FilterSettingsFactory::create(aiFilterEnabled: true),
            self::USER_ID,
        ));

        self::assertFalse($result->passed);
        self::assertSame('ai_filter', $result->stage);
        self::assertSame('другой стек', $result->reason);
        self::assertSame(12, $result->aiScore);
    }

    /**
     * Повторная оценка той же пары «вакансия и пользователь» не создаёт дубля и второго события.
     *
     * @return void
     */
    public function testRepeatedEvaluationIsIdempotent(): void
    {
        $handler = $this->createHandler([], new FakeAiVacancyFilter(new AiDecision(true, 50, 'ок')));
        $command = new FilterVacancyCommand(VacancyFactory::create(), FilterSettingsFactory::create(aiFilterEnabled: true), self::USER_ID);

        $handler->filterVacancy($command);
        $handler->filterVacancy($command);

        self::assertCount(1, $this->evaluations->evaluations);
        self::assertCount(1, $this->outbox->events);
    }

    /**
     * Повторная доставка уже оценённой пары: ни правила, ни модель не запускаются, событие не пишется,
     * итог восстанавливается из сохранённой оценки.
     *
     * @return void
     */
    public function testAlreadyEvaluatedPairSkipsModelAndRules(): void
    {
        $model = new FakeAiVacancyFilter(new AiDecision(false, 5, 'другой стек'));
        $handler = $this->createHandler([], $model);
        $command = new FilterVacancyCommand(VacancyFactory::create(), FilterSettingsFactory::create(aiFilterEnabled: true), self::USER_ID);
        $first = $handler->filterVacancy($command);

        $second = $handler->filterVacancy($command);

        self::assertSame(1, $model->callCount);
        self::assertCount(1, $this->outbox->events);
        self::assertEquals($first, $second);
    }

    /**
     * Итог простого отсева восстанавливается с именем правила и причиной.
     *
     * @return void
     */
    public function testStoredHardRejectionKeepsRuleNameAndReason(): void
    {
        $handler = $this->createHandler([new StopWordRule()], new FakeAiVacancyFilter(new AiDecision(true, 1, 'x')));
        $command = new FilterVacancyCommand(VacancyFactory::create(description: 'стартап'), FilterSettingsFactory::create(stopWords: ['стартап']), self::USER_ID);
        $first = $handler->filterVacancy($command);

        $second = $handler->filterVacancy($command);

        self::assertSame('hard:stop_word', $second->stage);
        self::assertEquals($first, $second);
    }

    /**
     * Обработчик не знает имён конкретных правил: новое правило добавляется без правки обработчика (TZ 8.4.4).
     *
     * @return void
     */
    public function testHandlerSourceDoesNotMentionConcreteRules(): void
    {
        $handlerSource = (string) file_get_contents(dirname(__DIR__, 5) . '/src/Module/Filter/Application/FilterVacancyHandler.php');

        foreach (['MinimumSalaryRule', 'CityRule', 'WorkFormatRule', 'EmploymentRule', 'StopWordRule', 'ExcludedCompanyRule'] as $ruleClass) {
            self::assertStringNotContainsString($ruleClass, $handlerSource);
        }
    }

    /**
     * Собирает обработчик с заданными правилами и моделью.
     *
     * @param list<\App\Module\Filter\Domain\HardFilterRuleInterface> $rules Правила в порядке проверки
     * @param FakeAiVacancyFilter $model Заглушка модели
     * @return FilterVacancyHandler Обработчик для проверки
     */
    private function createHandler(array $rules, FakeAiVacancyFilter $model): FilterVacancyHandler
    {
        return new FilterVacancyHandler($rules, $model, $this->evaluations, $this->outbox, new ImmediateTransactionRunner());
    }
}
