<?php

declare(strict_types=1);

namespace App\Module\Agent\Domain;

use DateTimeImmutable;

/**
 * Расписание «раз в N секунд»: первый запуск сразу, следующие — когда с прошлого прошёл интервал.
 */
final class IntervalSchedule implements ScheduleInterface
{
    /**
     * @param int $intervalSeconds Интервал между запусками, секунд
     */
    public function __construct(private readonly int $intervalSeconds)
    {
    }

    /**
     * Прошёл ли интервал с прошлого запуска.
     *
     * @param DateTimeImmutable $now Текущий момент
     * @param DateTimeImmutable|null $lastRunAt Прошлый запуск либо null, если запусков не было
     * @return bool true, если запусков не было или интервал прошёл
     */
    #[\Override]
    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRunAt): bool
    {
        return $lastRunAt === null || $now->getTimestamp() - $lastRunAt->getTimestamp() >= $this->intervalSeconds;
    }
}
