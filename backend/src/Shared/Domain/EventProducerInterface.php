<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Отправка сообщения в брокер. Возвращается только после подтверждения всеми копиями раздела.
 */
interface EventProducerInterface
{
    /**
     * Отправляет сообщение и дожидается подтверждения брокера.
     *
     * @param string $topic Топик
     * @param string $key Ключ сообщения
     * @param string $body Тело сообщения (JSON)
     * @param array<string, string> $headers Заголовки сообщения
     * @return void
     * @throws EventPublishFailedException Если брокер не подтвердил доставку
     */
    public function send(string $topic, string $key, string $body, array $headers): void;
}
