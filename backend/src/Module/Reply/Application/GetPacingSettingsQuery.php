<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Запрос настроек распределения откликов во времени.
 */
final class GetPacingSettingsQuery
{
    /**
     * @param string $userId UUID владельца
     */
    public function __construct(public readonly string $userId)
    {
    }
}
