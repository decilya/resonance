<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Ограничитель месячных расходов на платные языковые модели (по умолчанию 100 рублей).
 */
interface MonthlySpendGuardInterface
{
    /**
     * Можно ли сейчас обращаться к платным источникам.
     *
     * @return bool true, пока расходы за месяц не достигли предела
     */
    public function allowsPaidCall(): bool;

    /**
     * Учитывает расход после обращения к платному источнику.
     *
     * @param string $providerName Источник
     * @param int $tokensUsed Израсходовано токенов
     * @return void
     */
    public function recordSpend(string $providerName, int $tokensUsed): void;
}
