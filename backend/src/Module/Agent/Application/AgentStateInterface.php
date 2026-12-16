<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

use DateTimeImmutable;

/**
 * Состояние помощника: включён ли он и когда завершился последний цикл поиска.
 */
interface AgentStateInterface
{
    /**
     * Включён ли помощник (ставит ли планировщик новые задания).
     *
     * @return bool true, если включён
     */
    public function isRunning(): bool;

    /**
     * Включает помощника.
     *
     * @return void
     */
    public function start(): void;

    /**
     * Выключает помощника: новые задания не ставятся, начатая работа доводится до конца.
     *
     * @return void
     */
    public function stop(): void;

    /**
     * Записывает, что цикл поиска только что завершился (вызывает планировщик).
     *
     * @return void
     */
    public function recordCycle(): void;

    /**
     * Момент последнего цикла.
     *
     * @return DateTimeImmutable|null Момент либо null, если циклов ещё не было (это осмысленное «нет данных»)
     */
    public function lastCycleAt(): ?DateTimeImmutable;
}
