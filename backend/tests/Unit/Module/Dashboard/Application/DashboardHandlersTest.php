<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Dashboard\Application;

use App\Module\Dashboard\Application\ChartQuery;
use App\Module\Dashboard\Application\ChartQueryHandler;
use App\Module\Dashboard\Application\DailyCount;
use App\Module\Dashboard\Application\FilterStatsQuery;
use App\Module\Dashboard\Application\FilterStatsQueryHandler;
use App\Module\Dashboard\Application\ReasonCount;
use App\Module\Dashboard\Application\StatsQuery;
use App\Module\Dashboard\Application\StatsQueryHandler;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDashboardReadModel;
use Tests\Support\FixedClock;

/**
 * Тесты обработчиков сводки (TZ 8.9): показатели считаются по данным таблиц, интерфейс получает готовые числа.
 */
final class DashboardHandlersTest extends TestCase
{
    private FakeDashboardReadModel $readModel;

    private FixedClock $clock;

    /**
     * Готовит модель чтения и часы: 16 декабря 2026, 14:30 по Москве.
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
     * Показатели за сегодня и общие: числа берутся из модели чтения, остаток до предела — от предела окна.
     *
     * @return void
     */
    public function testStatsCombineTodayAndTotals(): void
    {
        $this->readModel->sentInPeriod = 12;
        $this->readModel->invitationsInPeriod = 2;
        $this->readModel->hardRejectedInPeriod = 40;
        $this->readModel->aiRejectedInPeriod = 7;
        $this->readModel->sentInLast24Hours = 150;
        $this->readModel->totalSent = 80;
        $this->readModel->totalInvitations = 12;

        $stats = (new StatsQueryHandler($this->readModel, $this->clock, 200))->getStats(new StatsQuery('user-1'));

        self::assertSame(12, $stats->sentToday);
        self::assertSame(40, $stats->rejectedByRulesToday);
        self::assertSame(7, $stats->rejectedByModelToday);
        self::assertSame(2, $stats->invitationsToday);
        self::assertSame(150, $stats->sentLast24Hours);
        self::assertSame(50, $stats->remainingToLimit);
        self::assertSame(80, $stats->totalSent);
        self::assertSame(12, $stats->totalInvitations);
        self::assertSame(15.0, $stats->invitationRatePercent);
    }

    /**
     * «Сегодня» отсчитывается от московской полуночи, а не от UTC.
     *
     * @return void
     */
    public function testTodayStartsAtMoscowMidnight(): void
    {
        (new StatsQueryHandler($this->readModel, $this->clock, 200))->getStats(new StatsQuery('user-1'));

        [$from, $to] = $this->readModel->requestedPeriods[0];
        self::assertSame('2026-12-16 00:00:00', $from->setTimezone(new DateTimeZone('Europe/Moscow'))->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-17 00:00:00', $to->setTimezone(new DateTimeZone('Europe/Moscow'))->format('Y-m-d H:i:s'));
    }

    /**
     * Нет отправок — доля приглашений равна нулю, а не делению на ноль; остаток не уходит в минус.
     *
     * @return void
     */
    public function testZeroSentAndOverLimitAreSafe(): void
    {
        $this->readModel->sentInLast24Hours = 250;

        $stats = (new StatsQueryHandler($this->readModel, $this->clock, 200))->getStats(new StatsQuery('user-1'));

        self::assertSame(0.0, $stats->invitationRatePercent);
        self::assertSame(0, $stats->remainingToLimit);
    }

    /**
     * График: дни без данных заполняются нулями, порядок — от старых к новым, последний день — сегодня.
     *
     * @return void
     */
    public function testChartFillsMissingDaysWithZeros(): void
    {
        $this->readModel->sentByDay = [new DailyCount('2026-12-14', 5), new DailyCount('2026-12-16', 3)];
        $this->readModel->invitationsByDay = [new DailyCount('2026-12-16', 1)];

        $chart = (new ChartQueryHandler($this->readModel, $this->clock))->getChart(new ChartQuery('user-1', 4));

        self::assertSame(['2026-12-13', '2026-12-14', '2026-12-15', '2026-12-16'], array_map(static fn ($point) => $point->date, $chart->points));
        self::assertSame([0, 5, 0, 3], array_map(static fn ($point) => $point->sent, $chart->points));
        self::assertSame([0, 0, 0, 1], array_map(static fn ($point) => $point->invitations, $chart->points));
    }

    /**
     * Причины отсева отдаются по убыванию количества.
     *
     * @return void
     */
    public function testFilterStatsAreSortedByCountDescending(): void
    {
        $this->readModel->rejectionReasons = [new ReasonCount('city', 3), new ReasonCount('ai_filter', 10), new ReasonCount('stop_word', 5)];

        $stats = (new FilterStatsQueryHandler($this->readModel, $this->clock))->getFilterStats(new FilterStatsQuery('user-1', 30));

        self::assertSame(['ai_filter', 'stop_word', 'city'], array_map(static fn ($entry) => $entry->reason, $stats->entries));
        self::assertSame(18, $stats->totalRejected);
    }
}
