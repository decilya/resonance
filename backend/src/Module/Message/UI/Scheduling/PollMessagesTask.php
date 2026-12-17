<?php

declare(strict_types=1);

namespace App\Module\Message\UI\Scheduling;

use App\Module\Agent\Application\ScheduledTaskInterface;
use App\Module\Agent\Domain\IntervalSchedule;
use App\Module\Agent\Domain\ScheduleInterface;
use App\Module\Message\Application\PollMessagesHandler;

/**
 * Задача планировщика «опрос переписки»: раз в 5 минут проверяет ответы работодателей, пока помощник включён.
 */
final class PollMessagesTask implements ScheduledTaskInterface
{
    private readonly IntervalSchedule $schedule;

    /**
     * @param PollMessagesHandler $pollMessages Опрос переписки по отправленным откликам
     */
    public function __construct(private readonly PollMessagesHandler $pollMessages)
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
        return 'poll-messages';
    }

    /**
     * Опрос идёт только при включённом помощнике.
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
     * Опрашивает переписку.
     *
     * @return void
     */
    #[\Override]
    public function run(): void
    {
        $this->pollMessages->pollMessages();
    }
}
