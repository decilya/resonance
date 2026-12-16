<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Находит обработчик по исходному топику сообщения.
 */
final class MessageRouter
{
    /** @var array<string, MessageHandlerInterface> Обработчики по топикам */
    private array $handlersByTopic = [];

    /**
     * @param iterable<MessageHandlerInterface> $handlers Все обработчики сообщений (собираются по метке app.message_handler)
     */
    public function __construct(iterable $handlers)
    {
        foreach ($handlers as $handler) {
            $this->handlersByTopic[$handler->topic()] = $handler;
        }
    }

    /**
     * Возвращает обработчик топика.
     *
     * @param string $topic Исходный топик сообщения
     * @return MessageHandlerInterface Обработчик
     * @throws UnknownTopicException Если для топика обработчика нет
     */
    public function handlerFor(string $topic): MessageHandlerInterface
    {
        return $this->handlersByTopic[$topic] ?? throw new UnknownTopicException(sprintf('Нет обработчика для топика %s', $topic));
    }
}
