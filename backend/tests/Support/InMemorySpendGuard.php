<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Letter\Application\MonthlySpendGuardInterface;

/**
 * Ограничитель расходов для тестов: бюджет задаётся числом токенов.
 */
final class InMemorySpendGuard implements MonthlySpendGuardInterface
{
    public int $spentTokens = 0;

    /**
     * @param int $tokenBudget Сколько токенов можно потратить на платных источниках
     */
    public function __construct(private readonly int $tokenBudget)
    {
    }

    /**
     * Можно ли обращаться к платным источникам.
     *
     * @return bool true, пока бюджет не исчерпан
     */
    public function allowsPaidCall(): bool
    {
        return $this->spentTokens < $this->tokenBudget;
    }

    /**
     * Записывает потраченные токены.
     *
     * @param string $providerName Источник
     * @param int $tokensUsed Токены
     * @return void
     */
    public function recordSpend(string $providerName, int $tokensUsed): void
    {
        $this->spentTokens += $tokensUsed;
    }
}
