<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Reply\Application;

use App\Module\Reply\Application\HhReplyOutcome;
use App\Module\Reply\Application\HhReplyStatus;
use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\HhSessionUnavailableException;
use App\Module\Reply\Application\SendReplyCommand;
use App\Module\Reply\Application\SendReplyHandler;
use App\Module\Reply\Application\SendReplyOutcome;
use App\Module\Reply\Domain\LimitReason;
use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\PacingStrategy;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Domain\ReplyToSend;
use App\Shared\Domain\RetrySchedule;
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
use Tests\Support\SendReplyHandlerFactory;
use Tests\Support\RecordingOutboxRecorder;

/**
 * Тесты обработчика отправки отклика (TZ 8.7).
 *
 * Границы подменены: hh.ru — заготовкой с заданным исходом, хранилище — памятью,
 * окно предела — счётчиком, время — зафиксировано (днём по Москве).
 */
final class SendReplyHandlerTest extends TestCase
{
    private const string REPLY_ID = '018f0000-0000-7000-8000-00000000cccc';

    private const string USER_ID = '018f0000-0000-7000-8000-00000000aaaa';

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
    #[\Override]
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
        self::assertSame(LimitReason::DailyWindow, $this->replies->limits[self::REPLY_ID][0]);
        self::assertSame($this->clock->now()->getTimestamp() + 900, $this->replies->limits[self::REPLY_ID][1]->getTimestamp());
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
     * Паузы повторов: после первой неудачи 30 секунд, после второй 5 минут (в тесте без разброса).
     *
     * @return void
     */
    public function testRetryDelaysFollowSchedule(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::TemporaryFailure, null, 'таймаут'));
        $handler = $this->createHandler($client);

        $afterFirst = $handler->sendReply($this->command(attemptNumber: 1));
        $afterSecond = $handler->sendReply($this->command(attemptNumber: 2));

        self::assertSame([SendReplyOutcome::RetryLater, 30], [$afterFirst->outcome, $afterFirst->delaySeconds]);
        self::assertSame([SendReplyOutcome::RetryLater, 300], [$afterSecond->outcome, $afterSecond->delaySeconds]);
    }

    /**
     * Третья неудача подряд: повторов нет, отклик в состоянии «ошибка», владелец уведомлён, сообщение — в очередь необработанных.
     *
     * @return void
     */
    public function testExhaustedRetriesGoToDeadLetter(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::TemporaryFailure, null, 'таймаут'));

        $result = $this->createHandler($client)->sendReply($this->command(attemptNumber: 3));

        self::assertSame(SendReplyOutcome::DeadLettered, $result->outcome);
        self::assertSame(ReplyStatus::Error, $this->replies->getToSend(self::REPLY_ID)->status);
        self::assertCount(1, $this->notifier->notifications);
        self::assertSame([], $this->window->reservations);
    }

    /**
     * Отправлено, но номер переписки не сообщён: отклик помечается отправленным (повторять нельзя), номер остаётся пустым.
     *
     * @return void
     */
    public function testSentWithoutNegotiationIdIsStillSent(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, null, ''));

        $result = $this->createHandler($client)->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Sent, $result->outcome);
        self::assertArrayNotHasKey(self::REPLY_ID, $this->replies->negotiationIds);
        self::assertNull($this->outbox->events[0]->payload['negotiationId']);
    }

    /**
     * Мягкий предел берётся из настройки, а не зашит: при пределах 10 и 12 уведомление говорит «осталось 2».
     *
     * @return void
     */
    public function testSoftLimitComesFromConfiguration(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'n', ''));
        for ($used = 1; $used < 10; ++$used) {
            $this->window->reserve(self::USER_ID, $this->clock->now());
        }
        $handler = SendReplyHandlerFactory::create(
            $this->replies,
            $client,
            $this->window,
            new PacingStrategy(new FixedRandom(0)),
            new class implements HhSessionStateProviderInterface {
                /**
                 * Условное состояние браузера.
                 *
                 * @param string $userId Владелец
                 * @return string JSON
                 */
                #[\Override]
                public function storageStateFor(string $userId): string
                {
                    return '{}';
                }
            },
            $this->pause,
            $this->notifier,
            $this->outbox,
            new ImmediateTransactionRunner(),
            $this->clock,
            new RetrySchedule(new FixedRandom(0)),
            10,
            12,
        );

        $handler->sendReply($this->command());

        self::assertSame(['Осталось 2 откликов за 24 часа'], $this->notifier->notifications);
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
        self::assertSame(LimitReason::HhLimit, $this->replies->limits[self::REPLY_ID][0]);
        // Отклик не ушёл: место в окне возвращено, иначе серия отказов hh.ru выбрала бы окно впустую.
        self::assertSame([], $this->window->reservations);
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
     * Нет данных входа: место в окне не занимается, hh.ru не тревожим, отправка на паузе, владелец уведомлён.
     *
     * @return void
     */
    public function testMissingHhSessionStopsWithoutReservingWindow(): void
    {
        $client = new FakeHhReplyClient(new HhReplyOutcome(HhReplyStatus::Sent, 'x', ''));
        $handler = $this->createHandler($client, sessionStateFailure: true);

        $result = $handler->sendReply($this->command());

        self::assertSame(SendReplyOutcome::Failed, $result->outcome);
        self::assertSame([], $this->window->reservations);
        self::assertSame([], $this->window->released);
        self::assertSame(0, $client->callCount);
        self::assertTrue($this->pause->isPaused());
        self::assertSame(ReplyStatus::Error, $this->replies->getToSend(self::REPLY_ID)->status);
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
     * @param bool $sessionStateFailure true — данных входа владельца «нет»
     * @return SendReplyHandler Обработчик для проверки
     */
    private function createHandler(FakeHhReplyClient $client, ?InMemoryReplyWindow $window = null, bool $sessionStateFailure = false): SendReplyHandler
    {
        $sessionState = new class ($sessionStateFailure) implements HhSessionStateProviderInterface {
            /**
             * @param bool $unavailable true — данных входа «нет»
             */
            public function __construct(private readonly bool $unavailable)
            {
            }

            /**
             * Отдаёт условное состояние браузера либо сообщает, что данных входа нет.
             *
             * @param string $userId Владелец
             * @return string JSON состояния
             * @throws HhSessionUnavailableException Если данных входа «нет»
             */
            #[\Override]
            public function storageStateFor(string $userId): string
            {
                return $this->unavailable ? throw new HhSessionUnavailableException('нет') : '{"cookies":[]}';
            }
        };

        return SendReplyHandlerFactory::create(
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
            new RetrySchedule(new FixedRandom(0)),
            180,
            200,
        );
    }

    /**
     * Задание на отправку с настройками по умолчанию (промежуток 30–180 с, ночная пауза включена).
     *
     * @param int $attemptNumber Номер попытки отправки
     * @return SendReplyCommand Задание
     */
    private function command(int $attemptNumber = 1): SendReplyCommand
    {
        return new SendReplyCommand(self::REPLY_ID, new PacingSettings(30, 180, true), $attemptNumber);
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
