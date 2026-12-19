<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Message\Application;

use App\Module\Message\Application\NegotiationFetchResult;
use App\Module\Message\Application\NegotiationMessage;
use App\Module\Message\Application\IncomingMessageRecorder;
use App\Module\Message\Application\MessageTypeResolver;
use App\Module\Message\Application\PollMessagesHandler;
use App\Module\Message\Application\TrackedReply;
use App\Module\Message\Domain\MessageClassifier;
use App\Module\Message\Domain\MessageSender;
use App\Module\Message\Domain\MessageType;
use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\HhSessionUnavailableException;
use App\Module\Reply\Domain\ReplyStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\Support\FakeAiMessageClassifier;
use Tests\Support\FakeConversationReplies;
use Tests\Support\FakeNegotiationsGateway;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryMessageRepository;
use Tests\Support\InMemorySendingPause;
use Tests\Support\RecordingOperatorNotifier;
use Tests\Support\RecordingOutboxRecorder;

/**
 * Тесты обработчика опроса входящих сообщений (TZ 8.8).
 */
final class PollMessagesHandlerTest extends TestCase
{
    private FakeNegotiationsGateway $gateway;

    private InMemoryMessageRepository $messages;

    private RecordingOperatorNotifier $notifier;

    private RecordingOutboxRecorder $outbox;

    private InMemorySendingPause $pause;

    private FakeAiMessageClassifier $aiClassifier;

    /**
     * Готовит заготовки границ.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->gateway = new FakeNegotiationsGateway();
        $this->messages = new InMemoryMessageRepository();
        $this->notifier = new RecordingOperatorNotifier();
        $this->outbox = new RecordingOutboxRecorder();
        $this->pause = new InMemorySendingPause();
        $this->aiClassifier = new FakeAiMessageClassifier(MessageType::Question);
    }

    /**
     * Приглашение: сообщение сохранено, событие записано, отклик получает состояние «приглашение»,
     * владелец уведомлён текстом и ссылкой.
     *
     * @return void
     */
    public function testInvitationIsSavedMovesReplyAndNotifies(): void
    {
        $replies = $this->replies();
        $this->gateway->stub('vac-1', NegotiationFetchResult::ok([$this->employerMessage('m1', 'Приглашаем вас на собеседование в четверг.')]));

        $result = $this->createHandler($replies)->pollMessages();

        self::assertSame(1, $result->checkedReplies);
        self::assertSame(1, $result->newMessages);
        self::assertCount(1, $this->messages->messages);
        self::assertSame(MessageType::Invitation, array_values($this->messages->messages)[0]->type);
        self::assertSame(ReplyStatus::Invitation, $replies->assignedStatuses['reply-1']);
        self::assertSame('message.received', $this->outbox->events[0]->topic);
        self::assertCount(1, $this->notifier->notifications);
        self::assertStringContainsString('Приглашаем вас на собеседование', $this->notifier->notifications[0]);
        self::assertStringContainsString('https://hh.ru/vacancy/1', $this->notifier->notifications[0]);
    }

    /**
     * Отказ переводит отклик в «отказ».
     *
     * @return void
     */
    public function testRejectionMovesReplyToRejected(): void
    {
        $replies = $this->replies();
        $this->gateway->stub('vac-1', NegotiationFetchResult::ok([$this->employerMessage('m1', 'К сожалению, мы выбрали другого кандидата.')]));

        $this->createHandler($replies)->pollMessages();

        self::assertSame(ReplyStatus::Rejected, $replies->assignedStatuses['reply-1']);
    }

    /**
     * Прочие сообщения работодателя переводят отклик в «пишут».
     *
     * @return void
     */
    public function testQuestionMovesReplyToWriting(): void
    {
        $replies = $this->replies();
        $this->gateway->stub('vac-1', NegotiationFetchResult::ok([$this->employerMessage('m1', 'Какой у вас опыт работы с PostgreSQL?')]));

        $this->createHandler($replies)->pollMessages();

        self::assertSame(ReplyStatus::Writing, $replies->assignedStatuses['reply-1']);
    }

    /**
     * Повторный опрос тех же сообщений не создаёт дублей, событий и уведомлений.
     *
     * @return void
     */
    public function testRepeatedPollDoesNotDuplicate(): void
    {
        $replies = $this->replies();
        $this->gateway->stub('vac-1', NegotiationFetchResult::ok([$this->employerMessage('m1', 'Какой у вас опыт?')]));
        $handler = $this->createHandler($replies);

        $handler->pollMessages();
        $secondRun = $handler->pollMessages();

        self::assertSame(0, $secondRun->newMessages);
        self::assertCount(1, $this->messages->messages);
        self::assertCount(1, $this->outbox->events);
        self::assertCount(1, $this->notifier->notifications);
    }

    /**
     * Неуверенное правило отдаётся модели; если и модель не уверена («прочее») — владелец это видит в уведомлении.
     *
     * @return void
     */
    public function testUncertainMessageGoesToModelAndUnknownIsFlagged(): void
    {
        $replies = $this->replies();
        $this->gateway->stub('vac-1', NegotiationFetchResult::ok([$this->employerMessage('m1', 'Добрый день.')]));
        $handler = $this->createHandler($replies, new FakeAiMessageClassifier(MessageType::Other));

        $handler->pollMessages();

        self::assertSame(MessageType::Other, array_values($this->messages->messages)[0]->type);
        self::assertStringContainsString('тип не определён', $this->notifier->notifications[0]);
    }

    /**
     * Уверенное правило модель не вызывает.
     *
     * @return void
     */
    public function testConfidentRuleSkipsModel(): void
    {
        $replies = $this->replies();
        $this->gateway->stub('vac-1', NegotiationFetchResult::ok([$this->employerMessage('m1', 'К сожалению, мы выбрали другого кандидата.')]));

        $this->createHandler($replies)->pollMessages();

        self::assertSame(0, $this->aiClassifier->callCount);
    }

    /**
     * Собственные сообщения соискателя не сохраняются и не уведомляют.
     *
     * @return void
     */
    public function testApplicantMessagesAreIgnored(): void
    {
        $replies = $this->replies();
        $this->gateway->stub('vac-1', NegotiationFetchResult::ok([new NegotiationMessage('m1', MessageSender::Applicant, 'Моё письмо', new DateTimeImmutable('2026-12-16T10:00:00+00:00'))]));

        $result = $this->createHandler($replies)->pollMessages();

        self::assertSame(0, $result->newMessages);
        self::assertSame([], $this->notifier->notifications);
    }

    /**
     * Сбой одной переписки не мешает остальным: она считается сбойной, остальные обрабатываются.
     *
     * @return void
     */
    public function testOneFailureDoesNotStopOthers(): void
    {
        $replies = new FakeConversationReplies([
            new TrackedReply('reply-1', 'user-1', 'vac-1', 'https://hh.ru/vacancy/1'),
            new TrackedReply('reply-2', 'user-1', 'vac-2', 'https://hh.ru/vacancy/2'),
        ]);
        $this->gateway->stub('vac-1', NegotiationFetchResult::temporaryFailure('таймаут'));
        $this->gateway->stub('vac-2', NegotiationFetchResult::ok([$this->employerMessage('m9', 'Какой у вас опыт?')]));

        $result = $this->createHandler($replies)->pollMessages();

        self::assertSame(2, $result->checkedReplies);
        self::assertSame(1, $result->failedReplies);
        self::assertSame(1, $result->newMessages);
    }

    /**
     * Устаревший вход: опрос останавливается, отправка откликов на паузе, владелец уведомлён.
     *
     * @return void
     */
    public function testExpiredAuthStopsPollingAndPausesSending(): void
    {
        $replies = new FakeConversationReplies([
            new TrackedReply('reply-1', 'user-1', 'vac-1', 'https://hh.ru/vacancy/1'),
            new TrackedReply('reply-2', 'user-1', 'vac-2', 'https://hh.ru/vacancy/2'),
        ]);
        $this->gateway->stub('vac-1', NegotiationFetchResult::authExpired());
        $this->gateway->stub('vac-2', NegotiationFetchResult::ok([$this->employerMessage('m9', 'Какой у вас опыт?')]));

        $result = $this->createHandler($replies)->pollMessages();

        self::assertTrue($this->pause->isPaused());
        self::assertSame(1, $result->checkedReplies);
        self::assertSame(0, $result->newMessages);
        self::assertStringContainsString('код', $this->notifier->notifications[0]);
    }

    /**
     * Нет данных входа: опрос останавливается, отправка на паузе, владелец уведомлён, hh.ru не тревожим.
     *
     * @return void
     */
    public function testMissingHhSessionPausesAndStops(): void
    {
        $replies = new FakeConversationReplies([
            new TrackedReply('reply-1', 'user-1', 'vac-1', 'https://hh.ru/vacancy/1'),
            new TrackedReply('reply-2', 'user-1', 'vac-2', 'https://hh.ru/vacancy/2'),
        ]);
        $this->gateway->stub('vac-1', NegotiationFetchResult::ok([$this->employerMessage('m1', 'Какой у вас опыт?')]));

        $result = $this->createHandler($replies, sessionUnavailable: true)->pollMessages();

        self::assertSame(1, $result->checkedReplies);
        self::assertSame(0, $result->newMessages);
        self::assertTrue($this->pause->isPaused());
        self::assertCount(1, $this->notifier->notifications);
    }

    /**
     * Собирает отклики под наблюдением: один отклик.
     *
     * @return FakeConversationReplies Заготовка
     */
    private function replies(): FakeConversationReplies
    {
        return new FakeConversationReplies([new TrackedReply('reply-1', 'user-1', 'vac-1', 'https://hh.ru/vacancy/1')]);
    }

    /**
     * Сообщение работодателя.
     *
     * @param string $hhMessageId Номер сообщения на hh.ru
     * @param string $text Текст
     * @return NegotiationMessage Сообщение
     */
    private function employerMessage(string $hhMessageId, string $text): NegotiationMessage
    {
        return new NegotiationMessage($hhMessageId, MessageSender::Employer, $text, new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
    }

    /**
     * Собирает обработчик.
     *
     * @param FakeConversationReplies $replies Отклики под наблюдением
     * @param FakeAiMessageClassifier|null $aiClassifier Классификатор моделью; по умолчанию с ответом «вопрос»
     * @param bool $sessionUnavailable true — данных входа владельца «нет»
     * @return PollMessagesHandler Обработчик
     */
    private function createHandler(FakeConversationReplies $replies, ?FakeAiMessageClassifier $aiClassifier = null, bool $sessionUnavailable = false): PollMessagesHandler
    {
        $sessionState = new class ($sessionUnavailable) implements HhSessionStateProviderInterface {
            /**
             * @param bool $unavailable true — данных входа «нет»
             */
            public function __construct(private readonly bool $unavailable)
            {
            }

            /**
             * Условное состояние браузера либо «данных входа нет».
             *
             * @param string $userId Владелец
             * @return string JSON
             * @throws HhSessionUnavailableException Если данных входа «нет»
             */
            #[\Override]
            public function storageStateFor(string $userId): string
            {
                return $this->unavailable ? throw new HhSessionUnavailableException('нет') : '{"cookies":[]}';
            }
        };

        return new PollMessagesHandler(
            $replies,
            $this->gateway,
            new MessageTypeResolver(new MessageClassifier(), $aiClassifier ?? $this->aiClassifier),
            new IncomingMessageRecorder($this->messages, $replies, $this->outbox, new ImmediateTransactionRunner()),
            $sessionState,
            $this->pause,
            $this->notifier,
            new NullLogger(),
        );
    }
}
