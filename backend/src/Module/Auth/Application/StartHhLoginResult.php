<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Результат начала входа в hh.ru.
 */
final class StartHhLoginResult
{
    /**
     * @param StartHhLoginStatus $status Итог начала входа
     */
    public function __construct(public readonly StartHhLoginStatus $status)
    {
    }
}
