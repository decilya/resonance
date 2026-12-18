<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Причины отсева: сколько вакансий отсеяно по каждому правилу и моделью (TZ 8.5.7).
 */
final readonly class FilterStatsResult
{
    /**
     * @param list<ReasonCount> $entries Причины по убыванию количества
     * @param int $totalRejected Всего отсеяно
     */
    public function __construct(
        public array $entries,
        public int $totalRejected,
    ) {
    }
}
