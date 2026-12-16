<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Agent\Application;

use App\Module\Agent\Application\AgentStatusQuery;
use App\Module\Agent\Application\AgentStatusQueryHandler;
use App\Module\Agent\Application\ConsumerLag;
use App\Module\Agent\Application\DeadLetterSize;
use App\Module\Agent\Application\HeartbeatReaderInterface;
use App\Module\Agent\Application\KafkaLagReporterInterface;
use App\Module\Agent\Application\ProcessHeartbeat;
use App\Module\Agent\Application\SentTodayCounterInterface;
use App\Module\Agent\Application\StartAgentHandler;
use App\Module\Agent\Application\StopAgentHandler;
use App\Shared\Domain\OutboxBacklogInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryAgentState;
use Tests\Support\InMemorySendingPause;

/**
 * Тесты управления помощником и состояния (TZ 8.10).
 */
final class AgentHandlersTest extends TestCase
{
    private InMemoryAgentState $state;

    private InMemorySendingPause $pause;

    private FixedClock $clock;

    /**
     * Готовит состояние и часы.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->state = new InMemoryAgentState();
        $this->pause = new InMemorySendingPause();
        $this->clock = new FixedClock(new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
    }

    /**
     * Включение запускает помощника; повторное включение сообщает, что он уже работал.
     *
     * @return void
     */
    public function testStartIsIdempotent(): void
    {
        $handler = new StartAgentHandler($this->state);

        $first = $handler->startAgent();
        $second = $handler->startAgent();

        self::assertTrue($first->running);
        self::assertFalse($first->wasAlreadyRunning);
        self::assertTrue($second->wasAlreadyRunning);
        self::assertTrue($this->state->isRunning());
    }

    /**
     * Выключение останавливает постановку новых заданий; повтор безопасен.
     *
     * @return void
     */
    public function testStopIsIdempotent(): void
    {
        $this->state->running = true;
        $handler = new StopAgentHandler($this->state);

        $first = $handler->stopAgent();
        $second = $handler->stopAgent();

        self::assertFalse($first->running);
        self::assertTrue($first->wasRunning);
        self::assertFalse($second->wasRunning);
        self::assertFalse($this->state->isRunning());
    }

    /**
     * Состояние собирает всё: работа, последний цикл, отклики, отставания, очереди, сердцебиения, отставание публикации.
     *
     * @return void
     */
    public function testStatusCombinesAllIndicators(): void
    {
        $this->state->running = true;
        $this->state->lastCycle = new DateTimeImmutable('2026-12-16T09:55:00+00:00');
        $this->pause->pause('капча');

        $status = $this->createHandler(
            lags: [new ConsumerLag('vacancy-filter', 12)],
            deadLetters: [new DeadLetterSize('dlq.reply.send', 0)],
            heartbeats: [
                new ProcessHeartbeat('vacancy-parser', new DateTimeImmutable('2026-12-16T09:59:40+00:00')),
                new ProcessHeartbeat('letter-writer', new DateTimeImmutable('2026-12-16T09:57:00+00:00')),
            ],
            unpublished: 3,
        )->getStatus(new AgentStatusQuery('user-1'));

        self::assertTrue($status->running);
        self::assertSame('2026-12-16T09:55:00+00:00', $status->lastCycleAt?->format(DATE_ATOM));
        self::assertSame(17, $status->sentToday);
        self::assertSame(3, $status->outboxBacklog);
        self::assertTrue($status->sendingPaused);
        self::assertSame('капча', $status->sendingPauseReason);
        self::assertSame(12, $status->consumerLags[0]->lag);
        self::assertSame([false, true], array_map(static fn ($heartbeat) => $heartbeat->stale, $status->heartbeats));
    }

    /**
     * Процесс без сердцебиения дольше 90 секунд считается протухшим.
     *
     * @return void
     */
    public function testHeartbeatStaleAfterNinetySeconds(): void
    {
        $status = $this->createHandler(
            heartbeats: [
                new ProcessHeartbeat('fresh', new DateTimeImmutable('2026-12-16T09:58:31+00:00')),
                new ProcessHeartbeat('stale', new DateTimeImmutable('2026-12-16T09:58:29+00:00')),
            ],
        )->getStatus(new AgentStatusQuery('user-1'));

        self::assertFalse($status->heartbeats[0]->stale);
        self::assertTrue($status->heartbeats[1]->stale);
        self::assertContains('Процесс stale не подаёт сердцебиение дольше 90 секунд', $status->alerts);
    }

    /**
     * Тревоги: отставание больше 100, непустая очередь необработанных, отставание публикации больше 50.
     *
     * @return void
     */
    public function testAlertsFollowThresholds(): void
    {
        $status = $this->createHandler(
            lags: [new ConsumerLag('vacancy-filter', 101), new ConsumerLag('letters', 100)],
            deadLetters: [new DeadLetterSize('dlq.reply.send', 2)],
            unpublished: 51,
        )->getStatus(new AgentStatusQuery('user-1'));

        self::assertCount(3, $status->alerts);
        self::assertContains('Отставание группы vacancy-filter: 101 сообщений', $status->alerts);
        self::assertContains('В очереди необработанных dlq.reply.send: 2', $status->alerts);
        self::assertContains('Отставание публикации исходящих событий: 51 строк', $status->alerts);
    }

    /**
     * Припаркованные исходящие события дают отдельную тревогу и не входят в отставание публикации.
     *
     * @return void
     */
    public function testParkedOutboxEventsRaiseSeparateAlert(): void
    {
        $handler = new AgentStatusQueryHandler(
            $this->state,
            $this->pause,
            new class implements KafkaLagReporterInterface {
                /**
                 * Отставаний нет.
                 *
                 * @return list<ConsumerLag> Пусто
                 */
                #[\Override]
                public function consumerLags(): array
                {
                    return [];
                }

                /**
                 * Очереди необработанных пусты.
                 *
                 * @return list<DeadLetterSize> Пусто
                 */
                #[\Override]
                public function deadLetterSizes(): array
                {
                    return [];
                }
            },
            new class implements HeartbeatReaderInterface {
                /**
                 * Сердцебиений нет.
                 *
                 * @return list<ProcessHeartbeat> Пусто
                 */
                #[\Override]
                public function readAll(): array
                {
                    return [];
                }
            },
            new class implements SentTodayCounterInterface {
                /**
                 * Сегодня ничего не отправлено.
                 *
                 * @param string $userId Владелец
                 * @return int Ноль
                 */
                #[\Override]
                public function countSentToday(string $userId): int
                {
                    return 0;
                }
            },
            new class implements OutboxBacklogInterface {
                /**
                 * В очереди на отправку пусто.
                 *
                 * @return int Ноль
                 */
                #[\Override]
                public function countUnpublished(): int
                {
                    return 0;
                }

                /**
                 * Три припаркованных события.
                 *
                 * @return int Три
                 */
                #[\Override]
                public function countParked(): int
                {
                    return 3;
                }
            },
            $this->clock,
        );

        $status = $handler->getStatus(new AgentStatusQuery('user-1'));

        self::assertSame(0, $status->outboxBacklog);
        self::assertSame(3, $status->parkedOutboxEvents);
        self::assertCount(1, $status->alerts);
        self::assertStringContainsString('app:outbox:requeue-parked', $status->alerts[0]);
    }

    /**
     * Циклов ещё не было — момент последнего цикла отсутствует, а не подменяется нулевой датой.
     *
     * @return void
     */
    public function testNoCycleYetKeepsNull(): void
    {
        $status = $this->createHandler()->getStatus(new AgentStatusQuery('user-1'));

        self::assertFalse($status->running);
        self::assertNull($status->lastCycleAt);
        self::assertSame([], $status->alerts);
    }

    /**
     * Собирает обработчик состояния с заготовками.
     *
     * @param list<ConsumerLag> $lags Отставания групп
     * @param list<DeadLetterSize> $deadLetters Размеры очередей необработанных
     * @param list<ProcessHeartbeat> $heartbeats Сердцебиения процессов
     * @param int $unpublished Неотправленных исходящих событий
     * @return AgentStatusQueryHandler Обработчик
     */
    private function createHandler(array $lags = [], array $deadLetters = [], array $heartbeats = [], int $unpublished = 0): AgentStatusQueryHandler
    {
        $lagReporter = new class ($lags, $deadLetters) implements KafkaLagReporterInterface {
            /**
             * @param list<ConsumerLag> $lags Отставания
             * @param list<DeadLetterSize> $deadLetters Размеры очередей
             */
            public function __construct(private readonly array $lags, private readonly array $deadLetters)
            {
            }

            /**
             * Отставания групп.
             *
             * @return list<ConsumerLag> Отставания
             */
            #[\Override]
            public function consumerLags(): array
            {
                return $this->lags;
            }

            /**
             * Размеры очередей необработанных.
             *
             * @return list<DeadLetterSize> Размеры
             */
            #[\Override]
            public function deadLetterSizes(): array
            {
                return $this->deadLetters;
            }
        };
        $heartbeatReader = new class ($heartbeats) implements HeartbeatReaderInterface {
            /**
             * @param list<ProcessHeartbeat> $heartbeats Сердцебиения
             */
            public function __construct(private readonly array $heartbeats)
            {
            }

            /**
             * Все сердцебиения.
             *
             * @return list<ProcessHeartbeat> Сердцебиения
             */
            #[\Override]
            public function readAll(): array
            {
                return $this->heartbeats;
            }
        };
        $sentToday = new class implements SentTodayCounterInterface {
            /**
             * Сколько откликов отправлено.
             *
             * @param string $userId Владелец
             * @return int Число
             */
            #[\Override]
            public function countSentToday(string $userId): int
            {
                return 17;
            }
        };
        $backlog = new class ($unpublished) implements OutboxBacklogInterface {
            /**
             * @param int $count Число неотправленных
             */
            public function __construct(private readonly int $count)
            {
            }

            /**
             * Число неотправленных событий.
             *
             * @return int Число
             */
            #[\Override]
            public function countUnpublished(): int
            {
                return $this->count;
            }

            /**
             * Припаркованных событий нет.
             *
             * @return int Ноль
             */
            #[\Override]
            public function countParked(): int
            {
                return 0;
            }
        };

        return new AgentStatusQueryHandler($this->state, $this->pause, $lagReporter, $heartbeatReader, $sentToday, $backlog, $this->clock);
    }
}
