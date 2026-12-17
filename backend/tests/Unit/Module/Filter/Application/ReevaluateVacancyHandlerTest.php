<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\Application;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\FilterVacancyCommand;
use App\Module\Filter\Application\FilterVacancyHandler;
use App\Module\Filter\Application\ReevaluateVacancyCommand;
use App\Module\Filter\Application\ReevaluateVacancyHandler;
use App\Module\Filter\Domain\Rules\StopWordRule;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAiVacancyFilter;
use Tests\Support\FilterSettingsFactory;
use Tests\Support\FixedOwner;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryFilterSettingsRepository;
use Tests\Support\InMemoryVacancyEvaluationRepository;
use Tests\Support\RecordingOutboxRecorder;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\InMemoryVacancyRepository;

/**
 * Тесты повторной оценки вакансии (ручное вмешательство): прежняя оценка снимается, вакансия оценивается заново
 * по текущим настройкам, пишется новое событие «вакансия оценена».
 */
final class ReevaluateVacancyHandlerTest extends TestCase
{
    private InMemoryVacancyEvaluationRepository $evaluations;

    private InMemoryFilterSettingsRepository $settings;

    private RecordingOutboxRecorder $outbox;

    private FakeAiVacancyFilter $model;

    private ReevaluateVacancyHandler $handler;

    private string $vacancyId;

    /**
     * Кладёт вакансию, прежнюю оценку «не прошла» и собирает обработчик.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $vacancies = new InMemoryVacancyRepository();
        $vacancy = VacancyFactory::create(hhVacancyId: '900', description: 'Работа в стартапе');
        $vacancies->insertIfNew($vacancy);
        $this->vacancyId = $vacancy->id;

        $this->evaluations = new InMemoryVacancyEvaluationRepository();
        $this->settings = new InMemoryFilterSettingsRepository();
        $this->outbox = new RecordingOutboxRecorder();
        $this->model = new FakeAiVacancyFilter(new AiDecision(true, 90, 'подходит'));
        $filter = new FilterVacancyHandler(
            [new StopWordRule()],
            $this->model,
            $this->evaluations,
            $this->outbox,
            new ImmediateTransactionRunner(),
        );
        $this->handler = new ReevaluateVacancyHandler($filter, $vacancies, $this->settings, $this->evaluations, new FixedOwner());

        // Прежняя настройка отсеивала вакансию стоп-словом.
        $this->settings->save(FixedOwner::ID, FilterSettingsFactory::create(stopWords: ['стартапе']));
        $filter->filterVacancy(new FilterVacancyCommand($vacancy, $this->settings->get(FixedOwner::ID), FixedOwner::ID));
    }

    /**
     * После смены настроек повторная оценка даёт новый итог и новое событие, а не старый сохранённый.
     *
     * @return void
     */
    public function testReevaluationUsesCurrentSettingsAndWritesNewEvent(): void
    {
        self::assertFalse($this->outbox->events[0]->payload['passed']);
        $this->settings->save(FixedOwner::ID, FilterSettingsFactory::create(aiFilterEnabled: true));

        $filterResult = $this->handler->reevaluate(new ReevaluateVacancyCommand($this->vacancyId));

        self::assertTrue($filterResult->passed);
        self::assertSame(1, $this->model->callCount);
        self::assertCount(2, $this->outbox->events);
        self::assertTrue($this->outbox->events[1]->payload['passed']);
    }

    /**
     * Несуществующая вакансия — исключение, прежние оценки не трогаются.
     *
     * @return void
     */
    public function testUnknownVacancyThrows(): void
    {
        $this->expectException(OutOfBoundsException::class);

        $this->handler->reevaluate(new ReevaluateVacancyCommand('018f0000-0000-7000-8000-00000000dead'));
    }
}
