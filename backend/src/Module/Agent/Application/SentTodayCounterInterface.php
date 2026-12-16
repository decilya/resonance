<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Открытый интерфейс сводки для помощника: сколько откликов отправлено сегодня.
 */
interface SentTodayCounterInterface
{
    /**
     * Считает отклики, отправленные с начала московских суток.
     *
     * @param string $userId UUID владельца
     * @return int Число откликов
     */
    public function countSentToday(string $userId): int;
}
