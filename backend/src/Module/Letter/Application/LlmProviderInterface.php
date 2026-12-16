<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Источник языковой модели (Ollama, DeepSeek ...). Реализации взаимозаменяемы:
 * добавление источника не меняет вызывающий код (TZ 6.3).
 */
interface LlmProviderInterface
{
    /**
     * Имя источника для журнала и предохранителя.
     *
     * @return string Имя, например "ollama"
     */
    public function name(): string;

    /**
     * Умеет ли источник работать с указанной моделью.
     *
     * @param string $model Имя модели
     * @return bool true, если модель этого источника
     */
    public function supports(string $model): bool;

    /**
     * Получает ответ модели.
     *
     * @param LlmRequest $request Запрос
     * @return LlmResponse Ответ с текстом и расходом токенов
     * @throws LlmUnavailableException Если источник недоступен или ответил ошибкой
     */
    public function complete(LlmRequest $request): LlmResponse;
}
