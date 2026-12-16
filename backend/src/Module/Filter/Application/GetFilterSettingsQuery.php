<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

/**
 * Запрос настроек отбора владельца.
 */
final class GetFilterSettingsQuery
{
    /**
     * @param string $userId UUID владельца
     */
    public function __construct(public readonly string $userId)
    {
    }
}
