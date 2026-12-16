<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Точка графика: отправки и приглашения за один день.
 */
final class ChartPoint
{
    /**
     * @param string $date День в формате Y-m-d (по Москве)
     * @param int $sent Сколько откликов отправлено
     * @param int $invitations Сколько приглашений получено
     */
    public function __construct(
        public readonly string $date,
        public readonly int $sent,
        public readonly int $invitations,
    ) {
    }
}
