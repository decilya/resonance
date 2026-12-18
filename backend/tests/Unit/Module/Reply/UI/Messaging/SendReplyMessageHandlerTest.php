<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Reply\UI\Messaging;

use App\Module\Reply\Application\HhReplyOutcome;
use App\Module\Reply\Application\HhReplyStatus;
use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\SendReplyHandler;
use App\Module\Reply\Domain\PacingStrategy;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Domain\ReplyToSend;
use App\Module\Reply\UI\Messaging\SendReplyMessageHandler;
use App\Shared\Application\Messaging\ConsumeOutcomeKind;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use App\Shared\Domain\RetrySchedule;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHhReplyClient;
use Tests\Support\FixedClock;
use Tests\Support\FixedRandom;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryPacingSettingsRepository;
use Tests\Support\InMemoryReplyRepository;
use Tests\Support\InMemoryReplyWindow;
use Tests\Support\InMemorySendingPause;
use Tests\Support\RecordingOperatorNotifier;
use Tests\Support\SendReplyHandlerFactory;
use Tests\Support\RecordingOutboxRecorder;

/**
 * Тесты адаптера «letter.generated → отправка отклика»: настройки берутся из хранилища, номер попытки — из заголовка,
 * исходы отправки сопоставляются с исходами сообщения.
 */
final class SendReplyMessageHandlerTest extends TestCase
{
    private const string REPLY_ID = '018f0000-0000-7000-8000-00000000cccc';

    private const string USER_ID = '018f0000-0000-7000-8000-00000000aaaa';

    private InMemoryReplyRepository $replies;

    private FixedClock $clock;

    /**
     * Кладёт в хранилище один отклик в очереди и ставит дневное время по Москве.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->clock = new FixedClock(new DateTimeImmutable('2026-12-16 14:00:00', new DateTimeZone('Europe/Moscow')));
        $this->replies = new InMemoryReplyRepository();
        $this->replies->add($this->reply(ReplyStatus::Queued));
    }

    /**
     * Обработчик отвечает за топик «письмо готово».
     *
     * @return void
     */
    public function testHandlesLetterGeneratedTopic(): void
    {
        self::assertSame('letter.generated', $this->createHandler(HhReplyStatus::Sent)->topic());
    }

    /**
     * Успешная отправка подтверждает сообщение.
     *
     * @return void
     */
    public function testSentReplyIsDone(): void
    {
        $outcome = $this->createHandler(HhReplyStatus::Sent)->handle($this->message());

        self::assertSame(ConsumeOutcomeKind::Done, $outcome->kind);
        self::assertSame(ReplyStatus::Sent, $this->replies->getToSend(self::REPLY_ID)->status);
    }

    /**
     * Повторная доставка уже отправленного отклика подтверждается, hh.ru второй раз не вызывается.
     *
     * @return void
     */
    public function testAlreadySentReplyIsDoneWithoutCallingHh(): void
    {
        $this->replies->add($this->reply(ReplyStatus::Sent));
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'neg-1', ''));

        $outcome = $this->createHandler(HhReplyStatus::Sent, $client)->handle($this->message());

        self::assertSame(ConsumeOutcomeKind::Done, $outcome->kind);
        self::assertSame(0, $client->callCount);
    }

    /**
     * «Повтор» от hh.ru — тоже готово: отклик на вакансию уже был.
     *
     * @return void
     */
    public function testDuplicateIsDone(): void
    {
        $outcome = $this->createHandler(HhReplyStatus::Duplicate)->handle($this->message());

        self::assertSame(ConsumeOutcomeKind::Done, $outcome->kind);
        self::assertSame(ReplyStatus::Duplicate, $this->replies->getToSend(self::REPLY_ID)->status);
    }

    /**
     * Ночью отправка откладывается: исход «отложить» с паузой до утра.
     *
     * @return void
     */
    public function testNightPostponesMessage(): void
    {
        $this->clock->travelTo(new DateTimeImmutable('2026-12-16 23:30:00', new DateTimeZone('Europe/Moscow')));

        $outcome = $this->createHandler(HhReplyStatus::Sent)->handle($this->message());

        self::assertSame(ConsumeOutcomeKind::Postpone, $outcome->kind);
        self::assertSame(7 * 3600 + 1800, $outcome->delaySeconds);
    }

    /**
     * Временная неудача на первой попытке — повтор через 30 секунд.
     *
     * @return void
     */
    public function testTemporaryFailureIsRetriedWithDelay(): void
    {
        $outcome = $this->createHandler(HhReplyStatus::TemporaryFailure)->handle($this->message());

        self::assertSame(ConsumeOutcomeKind::Retry, $outcome->kind);
        self::assertSame(30, $outcome->delaySeconds);
    }

    /**
     * Номер попытки берётся из заголовка: после третьей неудачи повторов нет, сообщение уходит в очередь необработанных.
     *
     * @return void
     */
    public function testAttemptNumberFromHeaderExhaustsRetries(): void
    {
        $outcome = $this->createHandler(HhReplyStatus::TemporaryFailure)->handle($this->message(attempt: 3));

        self::assertSame(ConsumeOutcomeKind::DeadLetter, $outcome->kind);
        self::assertSame(ReplyStatus::Error, $this->replies->getToSend(self::REPLY_ID)->status);
    }

    /**
     * Устаревший вход в hh.ru — постоянная неудача.
     *
     * @return void
     */
    public function testExpiredAuthIsDeadLettered(): void
    {
        $outcome = $this->createHandler(HhReplyStatus::AuthExpired)->handle($this->message());

        self::assertSame(ConsumeOutcomeKind::DeadLetter, $outcome->kind);
    }

    /**
     * Отклика нет в базе — постоянная неудача.
     *
     * @return void
     */
    public function testMissingReplyIsDeadLettered(): void
    {
        $outcome = $this->createHandler(HhReplyStatus::Sent)->handle($this->message(replyId: '018f0000-0000-7000-8000-00000000dead'));

        self::assertSame(ConsumeOutcomeKind::DeadLetter, $outcome->kind);
    }

    /**
     * Сообщение без владельца неразбираемо.
     *
     * @return void
     */
    public function testMessageWithoutUserIdIsMalformed(): void
    {
        $this->expectException(MalformedMessageException::class);

        $this->createHandler(HhReplyStatus::Sent)->handle(new InboundMessage('letter.generated', 0, 1, self::REPLY_ID, json_encode(['replyId' => self::REPLY_ID], JSON_THROW_ON_ERROR)));
    }

    /**
     * Собирает адаптер с настоящим обработчиком отправки и заглушкой hh.ru с заданным исходом.
     *
     * @param HhReplyStatus $hhStatus Исход отправки на hh.ru
     * @param FakeHhReplyClient|null $client Своя заглушка; по умолчанию — с указанным исходом
     * @return SendReplyMessageHandler Адаптер
     */
    private function createHandler(HhReplyStatus $hhStatus, ?FakeHhReplyClient $client = null): SendReplyMessageHandler
    {
        $sessionState = new class implements HhSessionStateProviderInterface {
            /**
             * Отдаёт условное состояние браузера.
             *
             * @param string $userId Владелец
             * @return string JSON состояния
             */
            #[\Override]
            public function storageStateFor(string $userId): string
            {
                return '{"cookies":[]}';
            }
        };

        return new SendReplyMessageHandler(
            SendReplyHandlerFactory::create(
                $this->replies,
                $client ?? new FakeHhReplyClient(new HhReplyOutcome($hhStatus, 'neg-1', '')),
                new InMemoryReplyWindow(),
                new PacingStrategy(new FixedRandom(0)),
                $sessionState,
                new InMemorySendingPause(),
                new RecordingOperatorNotifier(),
                new RecordingOutboxRecorder(),
                new ImmediateTransactionRunner(),
                $this->clock,
                new RetrySchedule(new FixedRandom(0)),
                180,
                200,
            ),
            new InMemoryPacingSettingsRepository(),
        );
    }

    /**
     * Собирает сообщение «письмо готово».
     *
     * @param string $replyId Номер отклика
     * @param int $attempt Номер попытки в заголовке
     * @return InboundMessage Сообщение
     */
    private function message(string $replyId = self::REPLY_ID, int $attempt = 1): InboundMessage
    {
        return new InboundMessage(
            'letter.generated',
            0,
            1,
            $replyId,
            json_encode(['replyId' => $replyId, 'vacancyId' => 'v-1', 'userId' => self::USER_ID], JSON_THROW_ON_ERROR),
            [InboundMessage::HEADER_ATTEMPT => (string) $attempt],
        );
    }

    /**
     * Собирает отклик для хранилища.
     *
     * @param ReplyStatus $status Состояние
     * @return ReplyToSend Отклик
     */
    private function reply(ReplyStatus $status): ReplyToSend
    {
        return new ReplyToSend(
            self::REPLY_ID,
            self::USER_ID,
            $status,
            new DateTimeImmutable('2026-12-16 10:00:00', new DateTimeZone('Europe/Moscow')),
            'Текст письма',
            'https://hh.ru/vacancy/100500',
            '9f3a',
        );
    }
}
