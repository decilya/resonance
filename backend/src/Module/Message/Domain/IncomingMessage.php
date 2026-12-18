<?php

declare(strict_types=1);

namespace App\Module\Message\Domain;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Входящее сообщение работодателя по отклику, сохранённое с распознанным типом.
 */
final readonly class IncomingMessage
{
    /**
     * @param string $id UUID сообщения
     * @param string $replyId UUID отклика
     * @param string $hhMessageId Номер сообщения на hh.ru; вместе с откликом уникален
     * @param MessageSender $sender Кто написал (не соискатель)
     * @param string $text Текст сообщения
     * @param MessageType $type Распознанный тип
     * @param DateTimeImmutable $receivedAt Когда сообщение получено
     * @throws InvalidArgumentException Если автор — сам соискатель
     */
    public function __construct(
        public string $id,
        public string $replyId,
        public string $hhMessageId,
        public MessageSender $sender,
        public string $text,
        public MessageType $type,
        public DateTimeImmutable $receivedAt,
    ) {
        if ($sender === MessageSender::Applicant) {
            throw new InvalidArgumentException('Собственные сообщения соискателя не сохраняются как входящие');
        }
    }
}
