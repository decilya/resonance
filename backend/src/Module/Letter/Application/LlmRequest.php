<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Запрос к языковой модели: какую модель просим, что говорим и сколько ждём.
 */
final class LlmRequest
{
    /**
     * @param string $model Желаемая модель (локальный источник использует её; платные — свою настроенную)
     * @param string $systemPrompt Системное сообщение с правилами
     * @param string $userPrompt Сообщение пользователя с данными
     * @param int $timeoutSeconds Сколько секунд ждать ответа (для письма — 120)
     */
    public function __construct(
        public readonly string $model,
        public readonly string $systemPrompt,
        public readonly string $userPrompt,
        public readonly int $timeoutSeconds,
    ) {
    }
}
