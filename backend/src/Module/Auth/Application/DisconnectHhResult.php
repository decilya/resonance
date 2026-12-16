<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Результат отключения hh.ru.
 */
final class DisconnectHhResult
{
    /**
     * @param bool $wasConnected true, если владелец был подключён до отключения
     */
    public function __construct(public readonly bool $wasConnected)
    {
    }
}
