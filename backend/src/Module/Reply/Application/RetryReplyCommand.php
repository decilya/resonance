<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Задание повторить отклик вручную (POST /replies/{id}/retry).
 */
final readonly class RetryReplyCommand
{
    /**
     * @param string $userId UUID владельца
     * @param string $replyId UUID отклика
     */
    public function __construct(
        public string $userId,
        public string $replyId,
    ) {
    }
}
