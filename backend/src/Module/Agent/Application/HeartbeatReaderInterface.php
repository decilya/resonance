<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Чтение сердцебиений процессов, которые записывает HeartbeatReporterInterface.
 */
interface HeartbeatReaderInterface
{
    /**
     * Все известные сердцебиения.
     *
     * @return list<ProcessHeartbeat> Сердцебиения процессов
     */
    public function readAll(): array;
}
