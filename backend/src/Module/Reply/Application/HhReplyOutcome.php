<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Итог обращения к hh.ru за отправкой отклика.
 */
final readonly class HhReplyOutcome
{
    /**
     * @param HhReplyStatus $status Исход попытки
     * @param string|null $negotiationId Номер переписки на hh.ru; есть только при успехе
     * @param string $message Пояснение процесса или ошибки (может быть пустым)
     */
    public function __construct(
        public HhReplyStatus $status,
        public ?string $negotiationId,
        public string $message,
    ) {
    }
}
