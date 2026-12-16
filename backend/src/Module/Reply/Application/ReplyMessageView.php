<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use DateTimeImmutable;

/**
 * Сообщение переписки по отклику для показа в интерфейсе.
 */
final class ReplyMessageView
{
    /**
     * @param string $id UUID сообщения
     * @param string $fromType Кто написал: employer, bot, system
     * @param string $text Текст
     * @param string $messageType Тип: invitation, question, survey, rejection, test, other
     * @param DateTimeImmutable $receivedAt Когда получено
     */
    public function __construct(
        public readonly string $id,
        public readonly string $fromType,
        public readonly string $text,
        public readonly string $messageType,
        public readonly DateTimeImmutable $receivedAt,
    ) {
    }
}
