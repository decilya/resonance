<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Dashboard\UI;

use App\Module\Agent\Application\AgentStatusQueryHandler;
use App\Module\Agent\Application\ConsumerLag;
use App\Module\Agent\Application\DeadLetterSize;
use App\Module\Agent\Application\HeartbeatReaderInterface;
use App\Module\Agent\Application\KafkaLagReporterInterface;
use App\Module\Agent\Application\ProcessHeartbeat;
use App\Module\Agent\Application\SentTodayCounterInterface;
use App\Module\Agent\Application\StartAgentHandler;
use App\Module\Agent\Application\StopAgentHandler;
use App\Module\Agent\UI\Http\AgentController;
use App\Module\Dashboard\Application\ChartQueryHandler;
use App\Module\Dashboard\Application\DailyCount;
use App\Module\Dashboard\Application\FilterStatsQueryHandler;
use App\Module\Dashboard\Application\ReasonCount;
use App\Module\Dashboard\Application\StatsQueryHandler;
use App\Module\Dashboard\UI\Http\DashboardController;
use App\Module\Dashboard\UI\Http\DaysQuery;
use App\Shared\Domain\OutboxBacklogInterface;
use App\Shared\Domain\OwnerProviderInterface;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Validator\Validation;
use Tests\Support\FakeDashboardReadModel;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryAgentState;
use Tests\Support\InMemorySendingPause;

/**
 * Тесты контроллеров сводки и управления помощником: форма ответов в camelCase (TZ 10).
 * Обработчики настоящие, источники данных — заготовки.
 */
final class DashboardAndAgentControllersTest extends TestCase
{
    private FakeDashboardReadModel $readModel;

    private FixedClock $clock;

    /**
     * Готовит заготовку модели чтения и часы (16 декабря 2026, 14:30 по Москве).
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->readModel = new FakeDashboardReadModel();
        $this->clock = new FixedClock(new DateTimeImmutable('2026-12-16 14:30:00', new DateTimeZone('Europe/Moscow')));
    }

    /**
     * Показатели главной страницы отдаются в camelCase.
     *
     * @return void
     */
    public function testStatsResponseShape(): void
    {
        $this->readModel->sentInPeriod = 5;
        $this->readModel->totalSent = 10;
        $this->readModel->totalInvitations = 2;

        $body = $this->decode($this->dashboardController()->stats());

        self::assertSame(5, $body['sentToday']);
        self::assertSame(10, $body['totalSent']);
        self::assertEquals(20, $body['invitationRatePercent']);
        self::assertArrayHasKey('remainingToLimit', $body);
    }

    /**
     * График и причины отсева: период берётся из запроса.
     *
     * @return void
     */
    public function testChartAndFilterStatsResponses(): void
    {
        $this->readModel->sentByDay = [new DailyCount('2026-12-16', 3)];
        $this->readModel->rejectionReasons = [new ReasonCount('city', 2), new ReasonCount('ai_filter', 5)];
        $controller = $this->dashboardController();

        $chart = $this->decode($controller->chart(new DaysQuery(2)));
        $filterStats = $this->decode($controller->filterStats(new DaysQuery(30)));

        self::assertSame([['date' => '2026-12-15', 'sent' => 0, 'invitations' => 0], ['date' => '2026-12-16', 'sent' => 3, 'invitations' => 0]], $chart['points']);
        self::assertSame(['entries' => [['reason' => 'ai_filter', 'count' => 5], ['reason' => 'city', 'count' => 2]], 'totalRejected' => 7], $filterStats);
    }

    /**
     * Период ограничен: от 1 до 365 дней.
     *
     * @return void
     */
    public function testDaysQueryIsBounded(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(0, $validator->validate(new DaysQuery(30)));
        self::assertCount(0, $validator->validate(new DaysQuery(365)));
        self::assertGreaterThan(0, count($validator->validate(new DaysQuery(0))));
        self::assertGreaterThan(0, count($validator->validate(new DaysQuery(366))));
    }

    /**
     * Включение и выключение помощника отвечают флагами; состояние показывает всё нужное интерфейсу.
     *
     * @return void
     */
    public function testAgentStartStopAndStatus(): void
    {
        $state = new InMemoryAgentState();
        $controller = $this->agentController($state);

        self::assertSame(['running' => true, 'wasAlreadyRunning' => false], $this->decode($controller->start()));
        self::assertSame(['running' => false, 'wasRunning' => true], $this->decode($controller->stop()));

        $state->lastCycle = new DateTimeImmutable('2026-12-16T09:55:00+00:00');
        $status = $this->decode($controller->status());
        self::assertFalse($status['running']);
        self::assertSame('2026-12-16T09:55:00+00:00', $status['lastCycleAt']);
        self::assertSame(4, $status['sentToday']);
        self::assertSame([['group' => 'letter-writer', 'lag' => 150]], $status['consumerLags']);
        self::assertSame(['Отставание группы letter-writer: 150 сообщений'], $status['alerts']);
        self::assertSame(
            [['processName' => 'vacancy-parser', 'lastBeatAt' => '2026-12-16T10:29:50+00:00', 'stale' => false]],
            $status['heartbeats'],
        );
    }

    /**
     * Собирает контроллер сводки.
     *
     * @return DashboardController Контроллер
     */
    private function dashboardController(): DashboardController
    {
        return new DashboardController(
            $this->owner(),
            new StatsQueryHandler($this->readModel, $this->clock, 200),
            new ChartQueryHandler($this->readModel, $this->clock),
            new FilterStatsQueryHandler($this->readModel, $this->clock),
        );
    }

    /**
     * Собирает контроллер помощника с заготовками источников.
     *
     * @param InMemoryAgentState $state Состояние помощника
     * @return AgentController Контроллер
     */
    private function agentController(InMemoryAgentState $state): AgentController
    {
        $lagReporter = new class implements KafkaLagReporterInterface {
            /**
             * Отставание групп.
             *
             * @return list<ConsumerLag> Отставания
             */
            #[\Override]
            public function consumerLags(): array
            {
                return [new ConsumerLag('letter-writer', 150)];
            }

            /**
             * Очереди необработанных (пусты).
             *
             * @return list<DeadLetterSize> Размеры
             */
            #[\Override]
            public function deadLetterSizes(): array
            {
                return [];
            }
        };
        $heartbeatReader = new class implements HeartbeatReaderInterface {
            /**
             * Сердцебиения: один свежий процесс.
             *
             * @return list<ProcessHeartbeat> Сердцебиения
             */
            #[\Override]
            public function readAll(): array
            {
                return [new ProcessHeartbeat('vacancy-parser', new DateTimeImmutable('2026-12-16T10:29:50+00:00'))];
            }
        };
        $sentToday = new class implements SentTodayCounterInterface {
            /**
             * Отправлено сегодня.
             *
             * @param string $userId Владелец
             * @return int Число
             */
            #[\Override]
            public function countSentToday(string $userId): int
            {
                return 4;
            }
        };
        $backlog = new class implements OutboxBacklogInterface {
            /**
             * Неотправленных событий нет.
             *
             * @return int Ноль
             */
            #[\Override]
            public function countUnpublished(): int
            {
                return 0;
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

        return new AgentController(
            $this->owner(),
            new StartAgentHandler($state),
            new StopAgentHandler($state),
            new AgentStatusQueryHandler($state, new InMemorySendingPause(), $lagReporter, $heartbeatReader, $sentToday, $backlog, new FixedClock(new DateTimeImmutable('2026-12-16T10:30:00+00:00'))),
        );
    }

    /**
     * Владелец для тестов.
     *
     * @return OwnerProviderInterface Владелец с фиксированным номером
     */
    private function owner(): OwnerProviderInterface
    {
        return new class implements OwnerProviderInterface {
            /**
             * Номер владельца.
             *
             * @return string Номер
             */
            #[\Override]
            public function ownerId(): string
            {
                return 'owner-1';
            }
        };
    }

    /**
     * Разбирает JSON-ответ.
     *
     * @param JsonResponse $response Ответ
     * @return array<string, mixed> Тело ответа
     */
    private function decode(JsonResponse $response): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }
}
