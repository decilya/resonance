<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Сигнал остановки процесса: получатель дорабатывает текущее сообщение, подтверждает его и выходит (TZ 5.3, п. 6).
 */
interface StopSignalInterface
{
    /**
     * Нужно ли остановиться.
     *
     * @return bool true, если процессу послали сигнал остановки
     */
    public function shouldStop(): bool;
}
