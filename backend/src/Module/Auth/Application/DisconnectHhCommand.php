<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Задание отключить hh.ru.
 */
final class DisconnectHhCommand
{
    /**
     * @param string $userId UUID владельца
     */
    public function __construct(public readonly string $userId)
    {
    }
}
