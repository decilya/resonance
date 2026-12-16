<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Переписка по отклику.
 */
final class ListReplyMessagesResult
{
    /**
     * @param list<ReplyMessageView> $messages Сообщения, старые первыми
     */
    public function __construct(public readonly array $messages)
    {
    }
}
