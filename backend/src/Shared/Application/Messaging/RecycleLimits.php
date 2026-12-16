<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Пределы плановой переработки процесса: по числу сообщений, времени или памяти (TZ 5.3, п. 7).
 * Это защита от накопления утечек в нативном клиенте Kafka; контейнер после выхода поднимается заново.
 */
final class RecycleLimits
{
    /**
     * @param int $maxMessages Сколько сообщений обработать до переработки
     * @param int $maxSeconds Сколько секунд проработать до переработки
     * @param int $maxMemoryBytes Сколько байт занятой памяти допустимо
     */
    public function __construct(
        public readonly int $maxMessages,
        public readonly int $maxSeconds,
        public readonly int $maxMemoryBytes,
    ) {
    }
}
