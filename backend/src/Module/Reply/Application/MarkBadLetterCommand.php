<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Задание пометить письмо отклика плохим.
 */
final readonly class MarkBadLetterCommand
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
