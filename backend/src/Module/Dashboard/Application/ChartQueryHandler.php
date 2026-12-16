<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

use App\Shared\Domain\ClockInterface;
use DateTimeZone;

/**
 * Строит график по дням. Дни без данных заполняются нулями, чтобы линия не имела разрывов.
 */
final class ChartQueryHandler
{
    /** Часовой пояс календарных суток. */
    private const TIMEZONE = 'Europe/Moscow';

    /**
     * @param DashboardReadModelInterface $readModel Запросы к таблицам
     * @param ClockInterface $clock Часы
     */
    public function __construct(
        private readonly DashboardReadModelInterface $readModel,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Собирает график за последние дни.
     *
     * @param ChartQuery $query Владелец и число дней
     * @return ChartResult Точки по дням, от старого к новому
     */
    public function getChart(ChartQuery $query): ChartResult
    {
        $today = $this->clock->now()->setTimezone(new DateTimeZone(self::TIMEZONE))->setTime(0, 0);
        $periodStart = $today->modify(sprintf('-%d days', $query->days - 1));
        $periodEnd = $today->modify('+1 day');

        $sentByDate = [];
        foreach ($this->readModel->sentPerDay($query->userId, $periodStart, $periodEnd) as $dailyCount) {
            $sentByDate[$dailyCount->date] = $dailyCount->count;
        }
        $invitationsByDate = [];
        foreach ($this->readModel->invitationsPerDay($query->userId, $periodStart, $periodEnd) as $dailyCount) {
            $invitationsByDate[$dailyCount->date] = $dailyCount->count;
        }

        $points = [];
        for ($dayIndex = 0; $dayIndex < $query->days; ++$dayIndex) {
            $date = $periodStart->modify(sprintf('+%d days', $dayIndex))->format('Y-m-d');
            $points[] = new ChartPoint($date, $sentByDate[$date] ?? 0, $invitationsByDate[$date] ?? 0);
        }

        return new ChartResult($points);
    }
}
