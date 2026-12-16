<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Результат пометки письма плохим.
 */
final class MarkBadLetterResult
{
    /**
     * @param string $replyId UUID отклика, чьё письмо помечено
     */
    public function __construct(public readonly string $replyId)
    {
    }
}
