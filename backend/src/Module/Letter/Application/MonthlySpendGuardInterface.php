<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Ограничитель месячных расходов на платные языковые модели (по умолчанию 100 рублей).
 *
 * Работает по схеме «зарезервировать — вызвать — уточнить»: проверка предела и занятие резерва
 * выполняются одной неделимой операцией, поэтому два параллельных письма не проскочат предел вместе.
 */
interface MonthlySpendGuardInterface
{
    /**
     * Атомарно проверяет, что предел месяца не достигнут, и резервирует ожидаемую стоимость вызова.
     *
     * @param string $providerName Платный источник (у каждого своя цена)
     * @return BudgetReservation Резерв занят либо отказ
     * @throws \InvalidArgumentException Если для источника не задана цена
     */
    public function reserve(string $providerName): BudgetReservation;

    /**
     * Заменяет резерв фактическим расходом после успешного вызова.
     *
     * @param string $providerName Источник, который ответил
     * @param BudgetReservation $reservation Резерв, занятый до вызова
     * @param int $tokensUsed Фактически израсходовано токенов
     * @return void
     */
    public function settle(string $providerName, BudgetReservation $reservation, int $tokensUsed): void;

    /**
     * Возвращает резерв, если вызов не состоялся (источник недоступен).
     *
     * @param BudgetReservation $reservation Резерв, занятый до вызова
     * @return void
     */
    public function release(BudgetReservation $reservation): void;
}
