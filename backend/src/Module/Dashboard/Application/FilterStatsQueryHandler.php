<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

use App\Shared\Domain\ClockInterface;
use DateTimeZone;

/**
 * Сводка причин отсева за период: сначала самые частые.
 */
final class FilterStatsQueryHandler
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
     * Собирает причины отсева.
     *
     * @param FilterStatsQuery $query Владелец и число дней
     * @return FilterStatsResult Причины по убыванию количества и общий итог
     */
    public function getFilterStats(FilterStatsQuery $query): FilterStatsResult
    {
        $today = $this->clock->now()->setTimezone(new DateTimeZone(self::TIMEZONE))->setTime(0, 0);
        $reasonCounts = $this->readModel->rejectionReasonCounts(
            $query->userId,
            $today->modify(sprintf('-%d days', $query->days - 1)),
            $today->modify('+1 day'),
        );

        // При равном количестве порядок задаёт имя причины: ответ одинаков при каждом запросе.
        usort($reasonCounts, static fn (ReasonCount $left, ReasonCount $right): int => [$right->count, $left->reason] <=> [$left->count, $right->reason]);

        return new FilterStatsResult($reasonCounts, array_sum(array_map(static fn (ReasonCount $reasonCount): int => $reasonCount->count, $reasonCounts)));
    }
}
