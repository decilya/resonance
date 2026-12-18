<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure\Llm;

use App\Module\Letter\Application\LlmProviderInterface;
use App\Module\Letter\Application\LlmRequest;
use App\Module\Letter\Application\LlmResponse;
use App\Module\Letter\Application\LlmUnavailableException;
use App\Shared\Infrastructure\Ollama\OllamaChatClient;
use App\Shared\Infrastructure\Ollama\OllamaUnavailableException;

/**
 * Локальная модель через Ollama (/api/chat): основной источник, расходов не имеет.
 * Ошибки сети и сервера превращаются в LlmUnavailableException.
 */
final readonly class OllamaLlmProvider implements LlmProviderInterface
{
    /**
     * @param OllamaChatClient $chat Обращение к Ollama
     */
    public function __construct(
        private OllamaChatClient $chat,
    ) {
    }

    /**
     * Имя источника.
     *
     * @return string "ollama"
     */
    #[\Override]
    public function name(): string
    {
        return 'ollama';
    }

    /**
     * Локальные модели Ollama называются «имя:тег»; облачные — без двоеточия.
     *
     * @param string $model Имя модели
     * @return bool true, если это локальная модель
     */
    #[\Override]
    public function supports(string $model): bool
    {
        return str_contains($model, ':');
    }

    /**
     * Просит локальную модель написать ответ.
     *
     * @param LlmRequest $request Запрос с моделью и сообщениями
     * @return LlmResponse Текст и число токенов (вход плюс выход)
     * @throws LlmUnavailableException При сетевой ошибке, коде 4xx/5xx или пустом ответе
     */
    #[\Override]
    public function complete(LlmRequest $request): LlmResponse
    {
        try {
            $reply = $this->chat->chat([
                'model' => $request->model,
                'stream' => false,
                'options' => ['temperature' => 0.7],
                'messages' => [
                    ['role' => 'system', 'content' => $request->systemPrompt],
                    ['role' => 'user', 'content' => $request->userPrompt],
                ],
            ], $request->timeoutSeconds);
        } catch (OllamaUnavailableException $failure) {
            throw new LlmUnavailableException($failure->getMessage(), 0, $failure);
        }
        if (trim($reply->content) === '') {
            throw new LlmUnavailableException('Ollama вернула пустой ответ');
        }

        return new LlmResponse(trim($reply->content), $reply->tokensUsed, $this->name());
    }
}
