<?php

declare(strict_types=1);

namespace App\Module\Agent\Domain;

use DateTimeImmutable;

/**
 * Расписание задачи планировщика: по текущему моменту и прошлому запуску отвечает, пора ли запускать.
 */
interface ScheduleInterface
{
    /**
     * Наступил ли срок очередного запуска.
     *
     * @param DateTimeImmutable $now Текущий момент
     * @param DateTimeImmutable|null $lastRunAt Момент прошлого запуска; null — задача ещё не запускалась (осмысленное «нет»)
     * @return bool true, если задачу пора запускать
     */
    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRunAt): bool;
}
