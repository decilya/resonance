<?php

declare(strict_types=1);

namespace App\Module\Message\Domain;

/**
 * Хранилище входящих сообщений. Уникальность — по паре «отклик и номер сообщения на hh.ru».
 */
interface MessageRepositoryInterface
{
    /**
     * Сохраняет сообщение, если такого ещё не было.
     *
     * @param IncomingMessage $message Сообщение
     * @return bool true, если сообщение новое и сохранено; false, если уже было
     */
    public function insertIfNew(IncomingMessage $message): bool;
}
