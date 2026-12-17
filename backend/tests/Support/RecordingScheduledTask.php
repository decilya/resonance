<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Agent\Application\ScheduledTaskInterface;
use App\Module\Agent\Domain\IntervalSchedule;
use App\Module\Agent\Domain\ScheduleInterface;
use RuntimeException;

/**
 * Задача планировщика для тестов: считает запуски и по требованию падает.
 */
final class RecordingScheduledTask implements ScheduledTaskInterface
{
    public int $runCount = 0;

    /**
     * @param string $name Имя задачи
     * @param bool $requiresRunningAgent Идёт ли задача только при включённом помощнике
     * @param bool $fails Падает ли задача при запуске
     * @param ScheduleInterface $schedule Расписание; по умолчанию раз в 300 секунд
     */
    public function __construct(
        private readonly string $name,
        private readonly bool $requiresRunningAgent,
        private readonly bool $fails = false,
        private readonly ScheduleInterface $schedule = new IntervalSchedule(300),
    ) {
    }

    /**
     * Имя задачи.
     *
     * @return string Имя
     */
    #[\Override]
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Нужна ли включённость помощника.
     *
     * @return bool Как задано
     */
    #[\Override]
    public function requiresRunningAgent(): bool
    {
        return $this->requiresRunningAgent;
    }

    /**
     * Расписание задачи.
     *
     * @return ScheduleInterface Как задано
     */
    #[\Override]
    public function schedule(): ScheduleInterface
    {
        return $this->schedule;
    }

    /**
     * Считает запуск; при настройке «падает» бросает исключение.
     *
     * @return void
     * @throws RuntimeException Если задача настроена падать
     */
    #[\Override]
    public function run(): void
    {
        ++$this->runCount;
        if ($this->fails) {
            throw new RuntimeException('задача упала');
        }
    }
}
