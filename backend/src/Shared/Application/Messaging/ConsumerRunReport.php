<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Итог работы получателя: почему вышел и сколько сообщений обработал.
 */
final class ConsumerRunReport
{
    /** Причина выхода: получен сигнал остановки. */
    public const REASON_STOP_SIGNAL = 'stop_signal';

    /** Причина выхода: плановая переработка по числу сообщений. */
    public const REASON_MESSAGE_LIMIT = 'message_limit';

    /** Причина выхода: плановая переработка по времени. */
    public const REASON_TIME_LIMIT = 'time_limit';

    /** Причина выхода: плановая переработка по памяти. */
    public const REASON_MEMORY_LIMIT = 'memory_limit';

    /**
     * @param string $exitReason Причина выхода (константы REASON_*)
     * @param int $processedCount Сколько сообщений обработано
     */
    public function __construct(
        public readonly string $exitReason,
        public readonly int $processedCount,
    ) {
    }
}
