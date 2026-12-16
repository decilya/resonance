<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Запрос показателей главной страницы для владельца.
 */
final class StatsQuery
{
    /**
     * @param string $userId UUID владельца
     */
    public function __construct(public readonly string $userId)
    {
    }
}
