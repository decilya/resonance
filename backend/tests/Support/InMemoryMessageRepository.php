<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Message\Domain\IncomingMessage;
use App\Module\Message\Domain\MessageRepositoryInterface;

/**
 * Хранилище сообщений в памяти: уникальность по паре «отклик и номер сообщения на hh.ru».
 */
final class InMemoryMessageRepository implements MessageRepositoryInterface
{
    /** @var array<string, IncomingMessage> Сообщения по ключу «отклик:номер» */
    public array $messages = [];

    /**
     * Сохраняет сообщение, если такого ещё не было.
     *
     * @param IncomingMessage $message Сообщение
     * @return bool true, если сообщение новое
     */
    #[\Override]
    public function insertIfNew(IncomingMessage $message): bool
    {
        $uniqueKey = $message->replyId . ':' . $message->hhMessageId;
        if (isset($this->messages[$uniqueKey])) {
            return false;
        }
        $this->messages[$uniqueKey] = $message;

        return true;
    }
}
