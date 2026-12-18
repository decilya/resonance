<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\UI\Messaging;

use App\Module\Letter\Application\ActiveResume;
use App\Module\Letter\Application\GenerateLetterHandler;
use App\Module\Letter\Application\LlmProviderInterface;
use App\Module\Letter\Application\LlmSpendLimitReachedException;
use App\Module\Letter\Domain\LetterValidator;
use App\Module\Letter\Domain\PromptBuilder;
use App\Module\Letter\UI\Messaging\GenerateLetterMessageHandler;
use App\Shared\Application\Messaging\ConsumeOutcomeKind;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\Support\FakeLlmProvider;
use Tests\Support\FakeReplyQueue;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryActiveResumeProvider;
use Tests\Support\InMemoryLetterSettingsRepository;
use Tests\Support\RecordingOutboxRecorder;
use Tests\Support\ThrowingLlmProvider;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\InMemoryVacancyRepository;

/**
 * Тесты адаптера «vacancy.filtered → письмо»: непрошедшие вакансии пропускаются, резюме и настройки собираются
 * из хранилищ, неудачи модели сопоставляются с исходами сообщения.
 */
final class GenerateLetterMessageHandlerTest extends TestCase
{
    private const string USER_ID = '018f0000-0000-7000-8000-00000000aaaa';

    private const string GOOD_LETTER = 'Пять лет пишу на PHP и Symfony. Делал высоконагруженные API с PostgreSQL и Kafka. Ваш стек совпадает с моим опытом.';

    private const string BAD_LETTER = 'Пять лет пишу на PHP и Symfony. Делал высоконагруженные API с PostgreSQL и Kafka. Буду рад обсудить детали. С уважением.';

    private InMemoryVacancyRepository $vacancies;

    private FakeReplyQueue $replyQueue;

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
        $this->replyQueue = new FakeReplyQueue();
        $this->outbox = new RecordingOutboxRecorder();
        $vacancy = VacancyFactory::create(hhVacancyId: '777');
        $this->vacancies->insertIfNew($vacancy);
        $this->vacancyId = $vacancy->id;
    }

    /**
     * Обработчик отвечает за топик «вакансия оценена».
     *
     * @return void
     */
    public function testHandlesFilteredTopic(): void
    {
        self::assertSame('vacancy.filtered', $this->createHandler(new FakeLlmProvider('ollama', [self::GOOD_LETTER]))->topic());
    }

    /**
     * Прошедшая вакансия: письмо написано, отклик поставлен в очередь, событие записано.
     *
     * @return void
     */
    public function testPassedVacancyGetsLetter(): void
    {
        $outcome = $this->createHandler(new FakeLlmProvider('ollama', [self::GOOD_LETTER]))->handle($this->message(passed: true));

        self::assertSame(ConsumeOutcomeKind::Done, $outcome->kind);
        self::assertCount(1, $this->replyQueue->queuedReplies);
        self::assertSame('letter.generated', $this->outbox->events[0]->topic);
    }

    /**
     * Отсеянная вакансия: письмо не пишется, модель не вызывается.
     *
     * @return void
     */
    public function testRejectedVacancyIsSkipped(): void
    {
        $model = new FakeLlmProvider('ollama', [self::GOOD_LETTER]);

        $outcome = $this->createHandler($model)->handle($this->message(passed: false));

        self::assertSame(ConsumeOutcomeKind::Done, $outcome->kind);
        self::assertSame([], $model->receivedRequests);
        self::assertSame([], $this->replyQueue->queuedReplies);
    }

    /**
     * Нет активного резюме — писать не с чем, постоянная неудача.
     *
     * @return void
     */
    public function testMissingResumeIsDeadLettered(): void
    {
        $outcome = $this->createHandler(new FakeLlmProvider('ollama', [self::GOOD_LETTER]), resume: null)->handle($this->message(passed: true));

        self::assertSame(ConsumeOutcomeKind::DeadLetter, $outcome->kind);
        self::assertStringContainsString('резюме', $outcome->reason);
    }

    /**
     * Предел расходов на платные модели исчерпан: отложить на час, это не неудача.
     *
     * @return void
     */
    public function testSpendLimitPostponesForOneHour(): void
    {
        $outcome = $this->createHandler(new ThrowingLlmProvider(new LlmSpendLimitReachedException('предел')))->handle($this->message(passed: true));

        self::assertSame(ConsumeOutcomeKind::Postpone, $outcome->kind);
        self::assertSame(3600, $outcome->delaySeconds);
    }

    /**
     * Недоступная модель — повтор по расписанию.
     *
     * @return void
     */
    public function testUnavailableModelIsRetried(): void
    {
        $outcome = $this->createHandler(new FakeLlmProvider('ollama', [self::GOOD_LETTER], available: false))->handle($this->message(passed: true));

        self::assertSame(ConsumeOutcomeKind::Retry, $outcome->kind);
    }

    /**
     * Письмо не прошло проверку за все попытки — постоянная неудача.
     *
     * @return void
     */
    public function testRejectedLetterIsDeadLettered(): void
    {
        $outcome = $this->createHandler(new FakeLlmProvider('ollama', [self::BAD_LETTER]))->handle($this->message(passed: true));

        self::assertSame(ConsumeOutcomeKind::DeadLetter, $outcome->kind);
    }

    /**
     * Вакансии нет в базе — постоянная неудача.
     *
     * @return void
     */
    public function testMissingVacancyIsDeadLettered(): void
    {
        $outcome = $this->createHandler(new FakeLlmProvider('ollama', [self::GOOD_LETTER]))
            ->handle($this->message(passed: true, vacancyId: '018f0000-0000-7000-8000-00000000dead'));

        self::assertSame(ConsumeOutcomeKind::DeadLetter, $outcome->kind);
    }

    /**
     * Сообщение без признака «прошла» неразбираемо.
     *
     * @return void
     */
    public function testMessageWithoutPassedFlagIsMalformed(): void
    {
        $this->expectException(MalformedMessageException::class);

        $this->createHandler(new FakeLlmProvider('ollama', [self::GOOD_LETTER]))
            ->handle(new InboundMessage('vacancy.filtered', 0, 1, '777', json_encode(['vacancyId' => $this->vacancyId, 'userId' => self::USER_ID], JSON_THROW_ON_ERROR)));
    }

    /**
     * Собирает адаптер с настоящим обработчиком генерации.
     *
     * @param LlmProviderInterface $model Источник модели
     * @param ActiveResume|null $resume Активное резюме; null — резюме нет
     * @return GenerateLetterMessageHandler Адаптер
     */
    private function createHandler(LlmProviderInterface $model, ?ActiveResume $resume = new ActiveResume('018f0000-0000-7000-8000-00000000bbbb', 'Пять лет PHP')): GenerateLetterMessageHandler
    {
        return new GenerateLetterMessageHandler(
            new GenerateLetterHandler($model, new PromptBuilder(), new LetterValidator(), $this->replyQueue, $this->outbox, new ImmediateTransactionRunner(), new NullLogger()),
            $this->vacancies,
            new InMemoryLetterSettingsRepository(),
            new InMemoryActiveResumeProvider($resume),
        );
    }

    /**
     * Собирает сообщение «вакансия оценена».
     *
     * @param bool $passed Прошла ли вакансия отбор
     * @param string|null $vacancyId Номер вакансии; по умолчанию вакансия из хранилища
     * @return InboundMessage Сообщение
     */
    private function message(bool $passed, ?string $vacancyId = null): InboundMessage
    {
        return new InboundMessage('vacancy.filtered', 0, 1, '777', json_encode([
            'vacancyId' => $vacancyId ?? $this->vacancyId,
            'userId' => self::USER_ID,
            'passed' => $passed,
            'stage' => 'passed',
            'reason' => 'ok',
        ], JSON_THROW_ON_ERROR));
    }
}
