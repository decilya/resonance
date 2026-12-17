<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

use App\Shared\Domain\ClockInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Ядро планировщика (TZ 4.3, п. 1): за один проход запускает задачи, чей срок наступил.
 *
 * Задачи поиска и опроса идут только при включённом помощнике; пока он выключен, их срок не «сгорает» и они идут
 * сразу после включения. Упавшая задача не мешает остальным и будет запущена по своему расписанию снова.
 * Каждая успешно выполненная задача помощника отмечает цикл (AgentStateInterface::recordCycle) — по ней
 * сводка показывает «последний цикл».
 */
final class Scheduler
{
    /** @var array<string, DateTimeImmutable> Момент последнего запуска по имени задачи */
    private array $lastRunAtByTask = [];

    /**
     * @param iterable<ScheduledTaskInterface> $tasks Задачи (контейнер собирает по метке app.scheduled_task)
     * @param AgentStateInterface $agentState Состояние помощника
     * @param ClockInterface $clock Часы
     * @param LoggerInterface $logger Журнал
     */
    public function __construct(
        private readonly iterable $tasks,
        private readonly AgentStateInterface $agentState,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Запускает задачи, срок которых наступил.
     *
     * @return void
     */
    public function runDueTasks(): void
    {
        foreach ($this->tasks as $task) {
            $now = $this->clock->now();
            if ($task->requiresRunningAgent() && !$this->agentState->isRunning()) {
                continue;
            }
            if (!$task->schedule()->isDue($now, $this->lastRunAtByTask[$task->name()] ?? null)) {
                continue;
            }

            $this->runTask($task, $now);
        }
    }

    /**
     * Выполняет одну задачу, запоминает запуск и отмечает цикл помощника.
     *
     * @param ScheduledTaskInterface $task Задача
     * @param DateTimeImmutable $startedAt Момент запуска
     * @return void
     */
    private function runTask(ScheduledTaskInterface $task, DateTimeImmutable $startedAt): void
    {
        // Запуск запоминаем до выполнения: упавшая задача повторится по расписанию, а не на каждом проходе.
        $this->lastRunAtByTask[$task->name()] = $startedAt;

        try {
            $task->run();
        } catch (Throwable $failure) {
            $this->logger->error('Задача планировщика упала', ['task' => $task->name(), 'exception' => $failure]);

            return;
        }

        if ($task->requiresRunningAgent()) {
            $this->agentState->recordCycle();
        }
    }
}
