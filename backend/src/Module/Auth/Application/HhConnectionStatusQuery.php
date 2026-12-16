<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Запрос состояния подключения hh.ru.
 */
final class HhConnectionStatusQuery
{
    /**
     * @param string $userId UUID владельца
     */
    public function __construct(public readonly string $userId)
    {
    }
}
