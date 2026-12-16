<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Запрос состояния помощника для владельца.
 */
final class AgentStatusQuery
{
    /**
     * @param string $userId UUID владельца
     */
    public function __construct(public readonly string $userId)
    {
    }
}
