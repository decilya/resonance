<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

use App\Module\Message\Domain\MessageType;

/**
 * Определение типа сообщения языковой моделью — для случаев, где правила не уверены.
 */
interface AiMessageClassifierInterface
{
    /**
     * Определяет тип сообщения. Сбой модели не бросает исключений и даёт «прочее»:
     * сообщение работодателя нельзя терять из-за недоступной модели.
     *
     * @param string $messageText Текст сообщения
     * @return MessageType Тип; «прочее», если модель не уверена или недоступна
     */
    public function classify(string $messageText): MessageType;
}
