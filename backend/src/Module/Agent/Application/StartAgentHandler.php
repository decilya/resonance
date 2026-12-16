<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Включает помощника: планировщик начинает ставить задания на поиск (TZ 8.10.1).
 */
final class StartAgentHandler
{
    /**
     * @param AgentStateInterface $state Состояние помощника
     */
    public function __construct(private readonly AgentStateInterface $state)
    {
    }

    /**
     * Включает помощника; повторное включение безопасно.
     *
     * @return StartAgentResult Работает ли помощник и был ли он включён раньше
     */
    public function startAgent(): StartAgentResult
    {
        $wasAlreadyRunning = $this->state->isRunning();
        $this->state->start();

        return new StartAgentResult(true, $wasAlreadyRunning);
    }
}
