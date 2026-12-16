<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

/**
 * Итог одного цикла опроса переписки.
 */
final class PollMessagesResult
{
    /**
     * @param int $checkedReplies Сколько откликов проверено
     * @param int $newMessages Сколько новых сообщений сохранено
     * @param int $failedReplies По скольким откликам запрос не удался (будут проверены в следующем цикле)
     */
    public function __construct(
        public readonly int $checkedReplies,
        public readonly int $newMessages,
        public readonly int $failedReplies,
    ) {
    }
}
