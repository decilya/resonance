<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Reply\Application;

use App\Module\Reply\Application\HhReplyOutcome;
use App\Module\Reply\Application\HhReplyStatus;
use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\SendReplyCommand;
use App\Module\Reply\Application\SendReplyHandler;
use App\Module\Reply\Application\SendReplyOutcome;
use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\PacingStrategy;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Domain\ReplyToSend;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHhReplyClient;
use Tests\Support\FixedClock;
use Tests\Support\FixedRandom;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryReplyRepository;
use Tests\Support\InMemoryReplyWindow;
use Tests\Support\InMemorySendingPause;
use Tests\Support\RecordingOperatorNotifier;
use Tests\Support\RecordingOutboxRecorder;

/**
 * Тесты обработчика отправки отклика (TZ 8.7).
 *
 * Границы подменены: hh.ru — заготовкой с заданным исходом, хранилище — памятью,
 * окно предела — счётчиком, время — зафиксировано (днём по Москве).
 */
final class SendReplyHandlerTest extends TestCase
{
    private const REPLY_ID = '018f0000-0000-7000-8000-00000000cccc';

    private const USER_ID = '018f0000-0000-7000-8000-00000000aaaa';

    private InMemoryReplyRepository $replies;

    private InMemoryReplyWindow $window;

    private InMemorySendingPause $pause;

    private RecordingOutboxRecorder $outbox;

    private RecordingOperatorNotifier $notifier;

    private FixedClock $clock;

    /**
     * Готовит хранилище с одним откликом в очереди и дневным временем по Москве.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->clock = new FixedClock(new DateTimeImmutable('2026-12-16 14:00:00', new DateTimeZone('Europe/Moscow')));
        $this->replies = new InMemoryReplyRepository();
        $this->replies->add($this->reply(ReplyStatus::Queued));
        $this->window = new InMemoryReplyWindow();
        $this->pause = new InMemorySendingPause();
        $this->outbox = new RecordingOutboxRecorder();
        $this->notifier = new RecordingOperatorNotifier();
    }

    /**
     * Успех: отклик помечен отправленным с номером переписки, записано событие reply.sent,
     * следующие отклики отодвинуты на случайный промежуток.
     *
     * @return void
     */
    public function testSuccessfulSendMarksSentAndWritesEvent(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'neg-42', ''));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Sent, $result->outcome);
        self::assertSame(ReplyStatus::Sent, $this->replies->getToSend(self::REPLY_ID)->status);
        self::assertSame('neg-42', $this->replies->negotiationIds[self::REPLY_ID]);
        self::assertSame('reply.sent', $this->outbox->events[0]->topic);
        self::assertSame(self::REPLY_ID, $this->outbox->events[0]->messageKey);
        self::assertSame(
            $this->clock->now()->getTimestamp() + 30,
            $this->replies->delayedUntil[self::USER_ID]->getTimestamp(),
        );
    }

    /**
     * Ночью отправка откладывается до утра, обращения к hh.ru нет и окно не тратится.
     *
     * @return void
     */
    public function testNightPostponesUntilMorningWithoutCallingHh(): void
    {
        $this->clock->travelTo(new DateTimeImmutable('2026-12-16 23:30:00', new DateTimeZone('Europe/Moscow')));
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'x', ''));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Postponed, $result->outcome);
        self::assertSame(7 * 3600 + 1800, $result->delaySeconds);
        self::assertSame(0, $client->callCount);
        self::assertSame([], $this->window->reservations);
    }

    /**
     * Суточный предел: отклик получает состояние «предел», отправка откладывается до освобождения места.
     *
     * @return void
     */
    public function testWindowLimitSetsLimitStatusAndPostpones(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'x', ''));
        $fullWindow = new InMemoryReplyWindow(limit: 0, secondsUntilFree: 900);

        $result = $this->createHandler($client, $fullWindow)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Postponed, $result->outcome);
        self::assertSame(900, $result->delaySeconds);
        self::assertSame(ReplyStatus::Limit, $this->replies->getToSend(self::REPLY_ID)->status);
        self::assertSame(0, $client->callCount);
    }

    /**
     * Мягкий предел: на 180-м отклике приходит уведомление «осталось 20».
     *
     * @return void
     */
    public function testSoftLimitNotifiesOwner(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'n', ''));
        for ($used = 1; $used < 180; ++$used) {
            $this->window->reserve(self::USER_ID, $this->clock->now());
        }

        $this->createHandler($client)->sendReply($this->command());

        self::assertCount(1, $this->notifier->notifications);
        self::assertStringContainsString('20', $this->notifier->notifications[0]);
    }

    /**
     * Повтор на ту же вакансию: состояние «повтор», резервация окна возвращается, события нет.
     *
     * @return void
     */
    public function testDuplicateMarksDuplicateAndReleasesSlot(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Duplicate, null, 'уже откликались'));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Duplicate, $result->outcome);
        self::assertSame(ReplyStatus::Duplicate, $this->replies->getToSend(self::REPLY_ID)->status);
        self::assertSame([], $this->window->reservations);
        self::assertSame([], $this->outbox->events);
    }

    /**
     * Проверка на робота: отправка ставится на паузу, владелец уведомлён, отклик в состоянии «ошибка».
     *
     * @return void
     */
    public function testCaptchaPausesSendingAndNotifies(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Captcha, null, 'нужна капча'));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Failed, $result->outcome);
        self::assertTrue($this->pause->isPaused());
        self::assertSame(ReplyStatus::Error, $this->replies->getToSend(self::REPLY_ID)->status);
        self::assertCount(1, $this->notifier->notifications);
        self::assertSame([], $this->window->reservations);
    }

    /**
     * Данные входа устарели: пауза и уведомление с просьбой ввести новый код (TZ 8.1.3).
     *
     * @return void
     */
    public function testExpiredAuthPausesSendingAndAsksForNewCode(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::AuthExpired, null, ''));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Failed, $result->outcome);
        self::assertTrue($this->pause->isPaused());
        self::assertStringContainsString('код', $this->notifier->notifications[0]);
    }

    /**
     * Временная неудача: отклик остаётся в очереди, место в окне возвращается, вызывающему — «повторить».
     *
     * @return void
     */
    public function testTemporaryFailureAsksForRetryAndKeepsQueued(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::TemporaryFailure, null, 'таймаут'));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::RetryLater, $result->outcome);
        self::assertSame('таймаут', $result->detail);
        self::assertSame(ReplyStatus::Queued, $this->replies->getToSend(self::REPLY_ID)->status);
        self::assertSame([], $this->window->reservations);
        self::assertFalse($this->pause->isPaused());
    }

    /**
     * Лимит самого hh.ru: состояние «предел», отправка откладывается на час.
     *
     * @return void
     */
    public function testHhLimitMarksLimitAndPostponesForAnHour(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::LimitReached, null, 'лимит hh'));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Postponed, $result->outcome);
        self::assertSame(3600, $result->delaySeconds);
        self::assertSame(ReplyStatus::Limit, $this->replies->getToSend(self::REPLY_ID)->status);
    }

    /**
     * Повторная доставка сообщения об уже отправленном отклике: ничего не делается (идемпотентность, TZ 8.7.8).
     *
     * @return void
     */
    public function testAlreadySentReplyIsNotSentAgain(): void
    {
        $this->replies->add($this->reply(ReplyStatus::Sent));
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'x', ''));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::AlreadyProcessed, $result->outcome);
        self::assertSame(0, $client->callCount);
        self::assertSame([], $this->outbox->events);
    }

    /**
     * Пауза отправки (капча, разлогин): отклик ждёт, hh.ru не тревожим.
     *
     * @return void
     */
    public function testPausedSendingPostpones(): void
    {
        $this->pause->pause('капча');
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'x', ''));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Postponed, $result->outcome);
        self::assertSame(0, $client->callCount);
    }

    /**
     * Отклик ещё не доступен по расписанию (available_at в будущем): откладываем до этого момента.
     *
     * @return void
     */
    public function testNotYetAvailableReplyIsPostponedUntilAvailable(): void
    {
        $this->replies->add($this->reply(ReplyStatus::Queued, $this->clock->now()->modify('+90 seconds')));
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'x', ''));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Postponed, $result->outcome);
        self::assertSame(90, $result->delaySeconds);
        self::assertSame(0, $client->callCount);
    }

    /**
     * Собирает обработчик.
     *
     * @param FakeHhReplyClient $client Заготовка hh.ru
     * @param InMemoryReplyWindow|null $window Окно предела; по умолчанию с пределом 200
     * @return SendReplyHandler Обработчик для проверки
     */
    private function createHandler(FakeHhReplyClient $client, ?InMemoryReplyWindow $window = null): SendReplyHandler
    {
        $sessionState = new class implements HhSessionStateProviderInterface {
            /**
             * Отдаёт условное состояние браузера.
             *
             * @param string $userId Владелец
             * @return string JSON состояния
             */
            public function storageStateFor(string $userId): string
            {
                return '{"cookies":[]}';
            }
        };

        return new SendReplyHandler(
            $this->replies,
            $client,
            $window ?? $this->window,
            new PacingStrategy(new FixedRandom(0)),
            $sessionState,
            $this->pause,
            $this->notifier,
            $this->outbox,
            new ImmediateTransactionRunner(),
            $this->clock,
        );
    }

    /**
     * Задание на отправку с настройками по умолчанию (промежуток 30–180 с, ночная пауза включена).
     *
     * @return SendReplyCommand Задание
     */
    private function command(): SendReplyCommand
    {
        return new SendReplyCommand(self::REPLY_ID, new PacingSettings(30, 180, true));
    }

    /**
     * Строит отклик для тестов.
     *
     * @param ReplyStatus $status Состояние отклика
     * @param DateTimeImmutable|null $availableAt Когда отклик доступен; по умолчанию — давно
     * @return ReplyToSend Отклик
     */
    private function reply(ReplyStatus $status, ?DateTimeImmutable $availableAt = null): ReplyToSend
    {
        return new ReplyToSend(
            self::REPLY_ID,
            self::USER_ID,
            $status,
            $availableAt ?? new DateTimeImmutable('2026-12-16 10:00:00', new DateTimeZone('Europe/Moscow')),
            'Текст письма',
            'https://hh.ru/vacancy/100500',
            '9f3a',
        );
    }
}
