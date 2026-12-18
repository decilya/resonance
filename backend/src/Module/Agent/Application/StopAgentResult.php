<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Итог выключения помощника.
 */
final readonly class StopAgentResult
{
    /**
     * @param bool $running Работает ли помощник после операции
     * @param bool $wasRunning true, если он был включён до выключения
     */
    public function __construct(
        public bool $running,
        public bool $wasRunning,
    ) {
    }
}
