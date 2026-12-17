<?php

declare(strict_types=1);

namespace App\Module\Vacancy\UI\Scheduling;

use App\Module\Agent\Application\ScheduledTaskInterface;
use App\Module\Agent\Domain\IntervalSchedule;
use App\Module\Agent\Domain\ScheduleInterface;
use App\Module\Vacancy\Application\EnqueueSearchRequestsHandler;

/**
 * Задача планировщика «поиск вакансий»: раз в 5 минут ставит задания на поиск, пока помощник включён.
 */
final class SearchRequestsTask implements ScheduledTaskInterface
{
    private readonly IntervalSchedule $schedule;

    /**
     * @param EnqueueSearchRequestsHandler $enqueueSearchRequests Постановка заданий на поиск
     */
    public function __construct(private readonly EnqueueSearchRequestsHandler $enqueueSearchRequests)
    {
        $this->schedule = new IntervalSchedule(300);
    }

    /**
     * Имя задачи.
     *
     * @return string Имя
     */
    #[\Override]
    public function name(): string
    {
        return 'search-requests';
    }

    /**
     * Поиск идёт только при включённом помощнике.
     *
     * @return bool Всегда true
     */
    #[\Override]
    public function requiresRunningAgent(): bool
    {
        return true;
    }

    /**
     * Расписание задачи: «раз в 5 минут».
     *
     * @return ScheduleInterface Расписание
     */
    #[\Override]
    public function schedule(): ScheduleInterface
    {
        return $this->schedule;
    }

    /**
     * Ставит задания на поиск.
     *
     * @return void
     */
    #[\Override]
    public function run(): void
    {
        $this->enqueueSearchRequests->enqueueSearchRequests();
    }
}
