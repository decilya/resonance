<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Задание повторить отклик вручную (POST /replies/{id}/retry).
 */
final class RetryReplyCommand
{
    /**
     * @param string $userId UUID владельца
     * @param string $replyId UUID отклика
     */
    public function __construct(
        public readonly string $userId,
        public readonly string $replyId,
    ) {
    }
}
