<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

use App\Module\Agent\Domain\ScheduleInterface;

/**
 * Периодическая задача планировщика: сама знает своё расписание и что делать. Метка app.scheduled_task ставится
 * контейнером автоматически, планировщик собирает задачи по ней.
 */
interface ScheduledTaskInterface
{
    /**
     * Имя задачи для журнала и учёта последнего запуска.
     *
     * @return string Короткое имя, уникальное среди задач
     */
    public function name(): string;

    /**
     * Идёт ли задача только при включённом помощнике (поиск, опрос) либо всегда (служебные).
     *
     * @return bool true, если задача ждёт включения помощника
     */
    public function requiresRunningAgent(): bool;

    /**
     * Расписание задачи: по нему планировщик решает, пора ли запускать.
     *
     * @return ScheduleInterface Расписание
     */
    public function schedule(): ScheduleInterface;

    /**
     * Выполняет задачу.
     *
     * @return void
     */
    public function run(): void;
}
