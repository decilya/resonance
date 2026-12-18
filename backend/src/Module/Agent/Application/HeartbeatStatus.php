<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

use DateTimeImmutable;

/**
 * Сердцебиение процесса с признаком протухания для показа в состоянии помощника.
 */
final readonly class HeartbeatStatus
{
    /**
     * @param string $processName Имя процесса
     * @param DateTimeImmutable $lastBeatAt Момент последнего удара
     * @param bool $stale true, если процесс не бился дольше 90 секунд
     */
    public function __construct(
        public string $processName,
        public DateTimeImmutable $lastBeatAt,
        public bool $stale,
    ) {
    }
}
