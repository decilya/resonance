<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Пределы плановой переработки процесса: по числу сообщений, времени или памяти (TZ 5.3, п. 7).
 * Это защита от накопления утечек в нативном клиенте Kafka; контейнер после выхода поднимается заново.
 */
final readonly class RecycleLimits
{
    /**
     * @param int $maxMessages Сколько сообщений обработать до переработки
     * @param int $maxSeconds Сколько секунд проработать до переработки
     * @param int $maxMemoryBytes Сколько байт занятой памяти допустимо
     */
    public function __construct(
        public int $maxMessages,
        public int $maxSeconds,
        public int $maxMemoryBytes,
    ) {
    }
}
