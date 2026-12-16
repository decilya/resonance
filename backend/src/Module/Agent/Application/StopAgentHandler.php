<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Выключает помощника: прекращается постановка новых заданий, а уже начатая работа
 * доводится до конца — сообщения не теряются (TZ 8.10.1).
 */
final class StopAgentHandler
{
    /**
     * @param AgentStateInterface $state Состояние помощника
     */
    public function __construct(private readonly AgentStateInterface $state)
    {
    }

    /**
     * Выключает помощника; повторное выключение безопасно.
     *
     * @return StopAgentResult Работает ли помощник и был ли он включён до этого
     */
    public function stopAgent(): StopAgentResult
    {
        $wasRunning = $this->state->isRunning();
        $this->state->stop();

        return new StopAgentResult(false, $wasRunning);
    }
}
