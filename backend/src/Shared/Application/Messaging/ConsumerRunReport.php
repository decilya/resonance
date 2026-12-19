<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Итог работы получателя: почему вышел и сколько сообщений обработал.
 */
final readonly class ConsumerRunReport
{
    /** Причина выхода: получен сигнал остановки. */
    public const string REASON_STOP_SIGNAL = 'stop_signal';

    /** Причина выхода: плановая переработка по числу сообщений. */
    public const string REASON_MESSAGE_LIMIT = 'message_limit';

    /** Причина выхода: плановая переработка по времени. */
    public const string REASON_TIME_LIMIT = 'time_limit';

    /** Причина выхода: плановая переработка по памяти. */
    public const string REASON_MEMORY_LIMIT = 'memory_limit';

    /** Причина выхода: брокер вернул ошибку чтения (контейнер перезапустит получателя). */
    public const string REASON_BROKER_ERROR = 'broker_error';

    /**
     * @param string $exitReason Причина выхода (константы REASON_*)
     * @param int $processedCount Сколько сообщений обработано
     */
    public function __construct(
        public string $exitReason,
        public int $processedCount,
    ) {
    }
}
