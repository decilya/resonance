<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Итог включения помощника.
 */
final class StartAgentResult
{
    /**
     * @param bool $running Работает ли помощник после операции
     * @param bool $wasAlreadyRunning true, если он уже был включён
     */
    public function __construct(
        public readonly bool $running,
        public readonly bool $wasAlreadyRunning,
    ) {
    }
}
