<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\UI\Messaging;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiFilterResponseInvalidException;
use App\Module\Filter\Application\AiFilterUnavailableException;
use App\Module\Filter\Application\AiVacancyFilterInterface;
use App\Module\Filter\Application\FilterVacancyHandler;
use App\Module\Filter\UI\Messaging\FilterVacancyMessageHandler;
use App\Shared\Application\Messaging\ConsumeOutcomeKind;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAiVacancyFilter;
use Tests\Support\FilterSettingsFactory;
use Tests\Support\FixedOwner;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryFilterSettingsRepository;
use Tests\Support\InMemoryVacancyEvaluationRepository;
use Tests\Support\RecordingOutboxRecorder;
use Tests\Support\ThrowingAiVacancyFilter;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\InMemoryVacancyRepository;

/**
 * Тесты адаптера «vacancy.parsed → отбор вакансии»: вакансия, настройки и владелец собираются из хранилищ,
 * неудачи модели сопоставляются с исходами сообщения.
 */
final class FilterVacancyMessageHandlerTest extends TestCase
{
    private InMemoryVacancyRepository $vacancies;

    private RecordingOutboxRecorder $outbox;

    private string $vacancyId;

    /**
     * Кладёт в хранилище одну вакансию.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->vacancies = new InMemoryVacancyRepository();
        $this->outbox = new RecordingOutboxRecorder();
        $vacancy = VacancyFactory::create(hhVacancyId: '555');
        $this->vacancies->insertIfNew($vacancy);
        $this->vacancyId = $vacancy->id;
    }

    /**
     * Обработчик отвечает за топик «вакансия найдена».
     *
     * @return void
     */
    public function testHandlesParsedTopic(): void
    {
        self::assertSame('vacancy.parsed', $this->createHandler(new FakeAiVacancyFilter(new AiDecision(true, 80, 'ok')))->topic());
    }

    /**
     * Вакансия оценена: событие «вакансия оценена» записано для владельца, сообщение подтверждается.
     *
     * @return void
     */
    public function testEvaluatedVacancyIsDoneWithEvent(): void
    {
        $outcome = $this->createHandler(new FakeAiVacancyFilter(new AiDecision(true, 80, 'подходит')))->handle($this->message($this->vacancyId));

        self::assertSame(ConsumeOutcomeKind::Done, $outcome->kind);
        self::assertCount(1, $this->outbox->events);
        self::assertSame('vacancy.filtered', $this->outbox->events[0]->topic);
        self::assertSame(FixedOwner::ID, $this->outbox->events[0]->payload['userId']);
        self::assertTrue($this->outbox->events[0]->payload['passed']);
    }

    /**
     * Недоступная модель — повтор по расписанию.
     *
     * @return void
     */
    public function testUnavailableModelIsRetried(): void
    {
        $outcome = $this->createHandler(new ThrowingAiVacancyFilter(new AiFilterUnavailableException('таймаут')))->handle($this->message($this->vacancyId));

        self::assertSame(ConsumeOutcomeKind::Retry, $outcome->kind);
    }

    /**
     * Модель нарушила форму ответа — постоянная неудача.
     *
     * @return void
     */
    public function testInvalidModelResponseIsDeadLettered(): void
    {
        $outcome = $this->createHandler(new ThrowingAiVacancyFilter(new AiFilterResponseInvalidException('не JSON')))->handle($this->message($this->vacancyId));

        self::assertSame(ConsumeOutcomeKind::DeadLetter, $outcome->kind);
    }

    /**
     * Вакансии нет в базе — повторять бессмысленно.
     *
     * @return void
     */
    public function testMissingVacancyIsDeadLettered(): void
    {
        $outcome = $this->createHandler(new FakeAiVacancyFilter(new AiDecision(true, 80, 'ok')))->handle($this->message('018f0000-0000-7000-8000-00000000dead'));

        self::assertSame(ConsumeOutcomeKind::DeadLetter, $outcome->kind);
    }

    /**
     * Сообщение без номера вакансии неразбираемо.
     *
     * @return void
     */
    public function testMessageWithoutVacancyIdIsMalformed(): void
    {
        $this->expectException(MalformedMessageException::class);

        $this->createHandler(new FakeAiVacancyFilter(new AiDecision(true, 80, 'ok')))
            ->handle(new InboundMessage('vacancy.parsed', 0, 1, '555', '{}'));
    }

    /**
     * Собирает адаптер с настоящим обработчиком отбора.
     *
     * @param AiVacancyFilterInterface $aiFilter Оценка моделью
     * @return FilterVacancyMessageHandler Адаптер
     */
    private function createHandler(AiVacancyFilterInterface $aiFilter): FilterVacancyMessageHandler
    {
        $settings = new InMemoryFilterSettingsRepository();
        $settings->save(FixedOwner::ID, FilterSettingsFactory::create(aiFilterEnabled: true));

        return new FilterVacancyMessageHandler(
            new FilterVacancyHandler([], $aiFilter, new InMemoryVacancyEvaluationRepository(), $this->outbox, new ImmediateTransactionRunner()),
            $this->vacancies,
            $settings,
            new FixedOwner(),
        );
    }

    /**
     * Собирает сообщение «вакансия найдена».
     *
     * @param string $vacancyId Номер вакансии в теле
     * @return InboundMessage Сообщение
     */
    private function message(string $vacancyId): InboundMessage
    {
        return new InboundMessage('vacancy.parsed', 0, 1, '555', json_encode(['vacancyId' => $vacancyId, 'hhVacancyId' => '555'], JSON_THROW_ON_ERROR));
    }
}
