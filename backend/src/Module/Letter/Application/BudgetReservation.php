<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Резерв месячного бюджета под один платный вызов: место занимается до вызова, а не после.
 */
final class BudgetReservation
{
    /**
     * @param bool $granted true, если бюджет позволяет вызов и резерв занят
     * @param int $reservedKopecks Сколько копеек зарезервировано; 0, если отказано
     */
    public function __construct(
        public readonly bool $granted,
        public readonly int $reservedKopecks,
    ) {
    }
}
