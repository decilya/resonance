<?php

declare(strict_types=1);

namespace App\Module\Agent\UI\Scheduling;

use App\Module\Agent\Application\ScheduledTaskInterface;
use App\Module\Agent\Domain\DailySchedule;
use App\Module\Agent\Domain\ScheduleInterface;
use App\Shared\Infrastructure\Maintenance\ExpiredDataPurger;
use DateTimeZone;
use Psr\Log\LoggerInterface;

/**
 * Задача планировщика «очистка»: раз в сутки в 04:00 по Москве удаляет устаревшие данные.
 * Идёт всегда, в том числе при выключенном помощнике: хранилище нужно чистить в любом случае.
 */
final class PurgeTask implements ScheduledTaskInterface
{
    private readonly DailySchedule $schedule;

    /**
     * @param ExpiredDataPurger $purger Очистка устаревших данных
     * @param LoggerInterface $logger Журнал
     */
    public function __construct(
        private readonly ExpiredDataPurger $purger,
        private readonly LoggerInterface $logger,
    ) {
        $this->schedule = new DailySchedule(4, 0, new DateTimeZone('Europe/Moscow'));
    }

    /**
     * Имя задачи.
     *
     * @return string Имя
     */
    #[\Override]
    public function name(): string
    {
        return 'purge';
    }

    /**
     * Очистка не зависит от включённости помощника.
     *
     * @return bool Всегда false
     */
    #[\Override]
    public function requiresRunningAgent(): bool
    {
        return false;
    }

    /**
     * Расписание задачи: «04:00 по Москве».
     *
     * @return ScheduleInterface Расписание
     */
    #[\Override]
    public function schedule(): ScheduleInterface
    {
        return $this->schedule;
    }

    /**
     * Выполняет очистку и пишет в журнал, сколько удалено.
     *
     * @return void
     */
    #[\Override]
    public function run(): void
    {
        $report = $this->purger->purge();
        $this->logger->info('Ежедневная очистка выполнена', ['outboxEvents' => $report->outboxEvents, 'logEntries' => $report->logEntries]);
    }
}
