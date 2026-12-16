<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Результат ручного подключения hh.ru.
 */
final class ImportHhSessionResult
{
    /**
     * @param ImportHhSessionStatus $status Итог подключения
     */
    public function __construct(public readonly ImportHhSessionStatus $status)
    {
    }
}
