<?php

declare(strict_types=1);

namespace App\Module\Agent\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Расписание «раз в сутки в заданное время по заданному часовому поясу».
 *
 * Если процесс был остановлен в нужный час, задача выполнится при первом проходе после запуска:
 * сутки отсчитываются по поясу расписания, а не по поясу переданных моментов.
 */
final class DailySchedule implements ScheduleInterface
{
    /**
     * @param int $hour Час запуска (0–23) в поясе расписания
     * @param int $minute Минута запуска (0–59)
     * @param DateTimeZone $timeZone Пояс, в котором отсчитываются сутки (для очистки — Москва)
     */
    public function __construct(
        private readonly int $hour,
        private readonly int $minute,
        private readonly DateTimeZone $timeZone,
    ) {
    }

    /**
     * Пора ли запускать: сегодняшний час наступил, а после него задача ещё не выполнялась.
     *
     * @param DateTimeImmutable $now Текущий момент
     * @param DateTimeImmutable|null $lastRunAt Прошлый запуск либо null, если запусков не было
     * @return bool true, если срок сегодняшнего запуска наступил и запуска после него не было
     */
    #[\Override]
    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRunAt): bool
    {
        $todaysSlot = $now->setTimezone($this->timeZone)->setTime($this->hour, $this->minute);

        return $now >= $todaysSlot && ($lastRunAt === null || $lastRunAt < $todaysSlot);
    }
}
