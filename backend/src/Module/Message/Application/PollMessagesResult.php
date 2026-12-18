<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

/**
 * Итог одного цикла опроса переписки.
 */
final readonly class PollMessagesResult
{
    /**
     * @param int $checkedReplies Сколько откликов проверено
     * @param int $newMessages Сколько новых сообщений сохранено
     * @param int $failedReplies По скольким откликам запрос не удался (будут проверены в следующем цикле)
     */
    public function __construct(
        public int $checkedReplies,
        public int $newMessages,
        public int $failedReplies,
    ) {
    }
}
