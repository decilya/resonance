<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Запрос распределения откликов по дням за последние дни.
 */
final readonly class ChartQuery
{
    /**
     * @param string $userId UUID владельца
     * @param int $days Сколько последних дней показать, включая сегодняшний
     */
    public function __construct(
        public string $userId,
        public int $days,
    ) {
    }
}
