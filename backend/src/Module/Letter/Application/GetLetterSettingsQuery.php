<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Запрос настроек писем владельца.
 */
final class GetLetterSettingsQuery
{
    /**
     * @param string $userId UUID владельца
     */
    public function __construct(public readonly string $userId)
    {
    }
}
