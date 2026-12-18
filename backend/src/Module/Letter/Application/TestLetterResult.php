<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Пробное письмо: что написала модель и что в нём не так (POST /llm/test-letter).
 */
final class TestLetterResult
{
    /**
     * @param string $letterText Текст письма без контактов владельца
     * @param string $providerName Источник, написавший письмо
     * @param int $tokensUsed Сколько токенов израсходовано
     * @param list<string> $violations Замечания проверки письма; пусто, если письмо подошло бы для отклика
     */
    public function __construct(
        public readonly string $letterText,
        public readonly string $providerName,
        public readonly int $tokensUsed,
        public readonly array $violations,
    ) {
    }
}
