<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

use App\Shared\Domain\ClockInterface;
use DateTimeZone;

/**
 * Считает показатели главной страницы. «Сегодня» — московские сутки (как и ночная пауза откликов).
 */
final class StatsQueryHandler
{
    /** Часовой пояс календарных суток. */
    private const TIMEZONE = 'Europe/Moscow';

    /**
     * @param DashboardReadModelInterface $readModel Запросы к таблицам
     * @param ClockInterface $clock Часы
     * @param int $dailyReplyLimit Суточный предел откликов (скользящее окно 24 часа)
     */
    public function __construct(
        private readonly DashboardReadModelInterface $readModel,
        private readonly ClockInterface $clock,
        private readonly int $dailyReplyLimit,
    ) {
    }

    /**
     * Собирает показатели.
     *
     * @param StatsQuery $query Владелец
     * @return StatsResult Показатели за сегодня и общие
     */
    public function getStats(StatsQuery $query): StatsResult
    {
        $now = $this->clock->now();
        $todayStart = $now->setTimezone(new DateTimeZone(self::TIMEZONE))->setTime(0, 0);
        $todayEnd = $todayStart->modify('+1 day');

        $totalSent = $this->readModel->countTotalSent($query->userId);
        $totalInvitations = $this->readModel->countTotalInvitations($query->userId);
        $sentInWindow = $this->readModel->countSentSince($query->userId, $now->modify('-24 hours'));

        return new StatsResult(
            $this->readModel->countSent($query->userId, $todayStart, $todayEnd),
            $this->readModel->countRejectedByRules($query->userId, $todayStart, $todayEnd),
            $this->readModel->countRejectedByModel($query->userId, $todayStart, $todayEnd),
            $this->readModel->countInvitations($query->userId, $todayStart, $todayEnd),
            $sentInWindow,
            max(0, $this->dailyReplyLimit - $sentInWindow),
            $totalSent,
            $totalInvitations,
            $totalSent === 0 ? 0.0 : round((float) $totalInvitations / (float) $totalSent * 100.0, 1),
        );
    }
}
