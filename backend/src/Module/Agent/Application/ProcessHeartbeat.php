<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

use DateTimeImmutable;

/**
 * Последнее сердцебиение процесса, как оно записано в Redis.
 */
final readonly class ProcessHeartbeat
{
    /**
     * @param string $processName Имя процесса
     * @param DateTimeImmutable $lastBeatAt Момент последнего удара
     */
    public function __construct(
        public string $processName,
        public DateTimeImmutable $lastBeatAt,
    ) {
    }
}
