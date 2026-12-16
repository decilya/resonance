<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Letter\Application\BudgetReservation;
use App\Module\Letter\Application\MonthlySpendGuardInterface;

/**
 * Ограничитель расходов для тестов: бюджет задаётся числом токенов, каждый резерв стоит одну «единицу».
 */
final class InMemorySpendGuard implements MonthlySpendGuardInterface
{
    /** Сколько единиц бюджета потрачено или зарезервировано. */
    public int $spent = 0;

    /** Сколько резервов возвращено без вызова. */
    public int $releasedCount = 0;

    /** Токены, которыми закрыт последний вызов. */
    public int $lastSettledTokens = 0;

    /**
     * @param int $budget Сколько единиц бюджета доступно
     */
    public function __construct(private readonly int $budget)
    {
    }

    /**
     * Резервирует единицу бюджета, пока он не исчерпан.
     *
     * @param string $providerName Источник
     * @return BudgetReservation Резерв либо отказ
     */
    #[\Override]
    public function reserve(string $providerName): BudgetReservation
    {
        if ($this->spent >= $this->budget) {
            return new BudgetReservation(false, 0);
        }
        ++$this->spent;

        return new BudgetReservation(true, 1);
    }

    /**
     * Запоминает фактический расход.
     *
     * @param string $providerName Источник
     * @param BudgetReservation $reservation Резерв
     * @param int $tokensUsed Токены
     * @return void
     */
    #[\Override]
    public function settle(string $providerName, BudgetReservation $reservation, int $tokensUsed): void
    {
        $this->lastSettledTokens = $tokensUsed;
    }

    /**
     * Возвращает резерв.
     *
     * @param BudgetReservation $reservation Резерв
     * @return void
     */
    #[\Override]
    public function release(BudgetReservation $reservation): void
    {
        --$this->spent;
        ++$this->releasedCount;
    }
}
