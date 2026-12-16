<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Число событий за один день (по московскому календарю).
 */
final class DailyCount
{
    /**
     * @param string $date День в формате Y-m-d
     * @param int $count Сколько событий в этот день
     */
    public function __construct(
        public readonly string $date,
        public readonly int $count,
    ) {
    }
}
