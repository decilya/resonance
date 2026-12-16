<?php

declare(strict_types=1);

namespace App\Module\Letter\Domain;

/**
 * Готовое задание для модели: системное сообщение (правила) и сообщение пользователя (данные).
 */
final class LetterPromptMessages
{
    /**
     * @param string $systemMessage Правила написания письма
     * @param string $userMessage Резюме, вакансия, тон, кодовое слово и замечания
     */
    public function __construct(
        public readonly string $systemMessage,
        public readonly string $userMessage,
    ) {
    }
}
