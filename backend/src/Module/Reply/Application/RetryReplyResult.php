<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Результат ручного повтора отклика.
 */
final class RetryReplyResult
{
    /**
     * @param RetryReplyStatus $status Итог повтора
     */
    public function __construct(public readonly RetryReplyStatus $status)
    {
    }
}
