<?php

declare(strict_types=1);

namespace App\Module\Agent\UI\Scheduling;

use App\Module\Agent\Application\ScheduledTaskInterface;
use App\Module\Agent\Domain\DailySchedule;
use App\Module\Agent\Domain\ScheduleInterface;
use App\Shared\Infrastructure\Maintenance\PurgeCommand;
use DateTimeZone;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Задача планировщика «очистка»: раз в сутки в 04:00 по Москве запускает app:maintenance:purge.
 * Идёт всегда, в том числе при выключенном помощнике: хранилище нужно чистить в любом случае.
 */
final class PurgeTask implements ScheduledTaskInterface
{
    private readonly DailySchedule $schedule;

    /**
     * @param PurgeCommand $purge Команда очистки: та же, что запускается вручную
     */
    public function __construct(private readonly PurgeCommand $purge)
    {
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
     * Выполняет очистку.
     *
     * @return void
     */
    #[\Override]
    public function run(): void
    {
        $this->purge->run(new ArrayInput([]), new NullOutput());
    }
}
