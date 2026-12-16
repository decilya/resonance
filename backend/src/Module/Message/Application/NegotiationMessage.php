<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

use App\Module\Message\Domain\MessageSender;
use DateTimeImmutable;

/**
 * Сообщение из переписки на hh.ru в том виде, как его отдал источник.
 */
final class NegotiationMessage
{
    /**
     * @param string $hhMessageId Номер сообщения на hh.ru
     * @param MessageSender $sender Автор
     * @param string $text Текст
     * @param DateTimeImmutable $receivedAt Время сообщения
     */
    public function __construct(
        public readonly string $hhMessageId,
        public readonly MessageSender $sender,
        public readonly string $text,
        public readonly DateTimeImmutable $receivedAt,
    ) {
    }
}
