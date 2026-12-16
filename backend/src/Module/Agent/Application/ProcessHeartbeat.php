<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

use DateTimeImmutable;

/**
 * Последнее сердцебиение процесса, как оно записано в Redis.
 */
final class ProcessHeartbeat
{
    /**
     * @param string $processName Имя процесса
     * @param DateTimeImmutable $lastBeatAt Момент последнего удара
     */
    public function __construct(
        public readonly string $processName,
        public readonly DateTimeImmutable $lastBeatAt,
    ) {
    }
}
