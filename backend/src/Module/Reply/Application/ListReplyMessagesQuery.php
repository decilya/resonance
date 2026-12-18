<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Запрос переписки по отклику.
 */
final readonly class ListReplyMessagesQuery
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
