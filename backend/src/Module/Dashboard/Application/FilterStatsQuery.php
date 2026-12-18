<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Запрос причин отсева за последние дни.
 */
final readonly class FilterStatsQuery
{
    /**
     * @param string $userId UUID владельца
     * @param int $days Сколько последних дней учесть, включая сегодняшний
     */
    public function __construct(
        public string $userId,
        public int $days,
    ) {
    }
}
