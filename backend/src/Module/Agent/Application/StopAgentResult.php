<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Итог выключения помощника.
 */
final class StopAgentResult
{
    /**
     * @param bool $running Работает ли помощник после операции
     * @param bool $wasRunning true, если он был включён до выключения
     */
    public function __construct(
        public readonly bool $running,
        public readonly bool $wasRunning,
    ) {
    }
}
