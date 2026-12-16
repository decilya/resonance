<?php

declare(strict_types=1);

namespace App\Module\Message\Infrastructure;

use App\Module\Message\Domain\IncomingMessage;
use App\Module\Message\Domain\MessageRepositoryInterface;
use Doctrine\DBAL\Connection;

/**
 * Хранилище сообщений на PostgreSQL: уникальный ключ (reply_id, hh_message_id) и ON CONFLICT DO NOTHING.
 */
final class DoctrineMessageRepository implements MessageRepositoryInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Вставляет сообщение, если такого номера по отклику ещё не было.
     *
     * @param IncomingMessage $message Сообщение
     * @return bool true, если строка вставлена
     */
    #[\Override]
    public function insertIfNew(IncomingMessage $message): bool
    {
        $insertedRows = $this->connection->executeStatement(
            'INSERT INTO messages (id, reply_id, hh_message_id, from_type, text, message_type, received_at)
             VALUES (:id, :replyId, :hhMessageId, :fromType, :text, :messageType, :receivedAt)
             ON CONFLICT (reply_id, hh_message_id) DO NOTHING',
            [
                'id' => $message->id,
                'replyId' => $message->replyId,
                'hhMessageId' => $message->hhMessageId,
                'fromType' => $message->sender->value,
                'text' => $message->text,
                'messageType' => $message->type->value,
                'receivedAt' => $message->receivedAt->format('Y-m-d H:i:sP'),
            ],
        );

        return $insertedRows === 1;
    }
}
