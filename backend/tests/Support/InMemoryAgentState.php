<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Agent\Application\AgentStateInterface;
use DateTimeImmutable;

/**
 * Состояние помощника для тестов: включён ли и когда был последний цикл.
 */
final class InMemoryAgentState implements AgentStateInterface
{
    public bool $running = false;

    public ?DateTimeImmutable $lastCycle = null;

    /**
     * Включён ли помощник.
     *
     * @return bool Флаг
     */
    public function isRunning(): bool
    {
        return $this->running;
    }

    /**
     * Включает помощника.
     *
     * @return void
     */
    public function start(): void
    {
        $this->running = true;
    }

    /**
     * Выключает помощника.
     *
     * @return void
     */
    public function stop(): void
    {
        $this->running = false;
    }

    /**
     * Момент последнего цикла.
     *
     * @return DateTimeImmutable|null Момент или null, если циклов ещё не было
     */
    public function lastCycleAt(): ?DateTimeImmutable
    {
        return $this->lastCycle;
    }

    /**
     * Записывает завершение цикла.
     *
     * @return void
     */
    public function recordCycle(): void
    {
        $this->lastCycle = new DateTimeImmutable();
    }
}
