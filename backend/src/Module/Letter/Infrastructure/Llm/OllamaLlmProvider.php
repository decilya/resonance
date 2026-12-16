<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure\Llm;

use App\Module\Letter\Application\LlmProviderInterface;
use App\Module\Letter\Application\LlmRequest;
use App\Module\Letter\Application\LlmResponse;
use App\Module\Letter\Application\LlmUnavailableException;
use JsonException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Локальная модель через Ollama (/api/chat): основной источник, расходов не имеет.
 * Ошибки сети и сервера превращаются в LlmUnavailableException.
 */
final class OllamaLlmProvider implements LlmProviderInterface
{
    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param string $ollamaBaseUrl Адрес Ollama, например http://ollama:11434
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $ollamaBaseUrl,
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
            $response = $this->httpClient->request('POST', rtrim($this->ollamaBaseUrl, '/') . '/api/chat', [
                'json' => [
                    'model' => $request->model,
                    'stream' => false,
                    'options' => ['temperature' => 0.7],
                    'messages' => [
                        ['role' => 'system', 'content' => $request->systemPrompt],
                        ['role' => 'user', 'content' => $request->userPrompt],
                    ],
                ],
                'timeout' => $request->timeoutSeconds,
            ]);
            if ($response->getStatusCode() >= 400) {
                throw new LlmUnavailableException(sprintf('Ollama ответила кодом %d', $response->getStatusCode()));
            }
            $answer = $response->toArray();
        } catch (TransportException | JsonException $failure) {
            throw new LlmUnavailableException('Ollama недоступна', 0, $failure);
        }

        $message = $answer['message'] ?? null;
        $content = is_array($message) ? ($message['content'] ?? null) : null;
        if (!is_string($content) || trim($content) === '') {
            throw new LlmUnavailableException('Ollama вернула пустой ответ');
        }

        $inputTokens = is_int($answer['prompt_eval_count'] ?? null) ? $answer['prompt_eval_count'] : 0;
        $outputTokens = is_int($answer['eval_count'] ?? null) ? $answer['eval_count'] : 0;

        return new LlmResponse(trim($content), $inputTokens + $outputTokens, $this->name());
    }
}
