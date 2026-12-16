<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Запрос переписки по отклику.
 */
final class ListReplyMessagesQuery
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
