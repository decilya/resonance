<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure\Llm;

use App\Module\Letter\Application\LlmProviderInterface;
use App\Module\Letter\Application\LlmRequest;
use App\Module\Letter\Application\LlmResponse;
use App\Module\Letter\Application\LlmUnavailableException;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Платный запасной источник DeepSeek (API в формате OpenAI /chat/completions).
 * Используется своя настроенная модель, а не та, что запрошена для локального источника.
 * Без ключа недоступен: ни одного обращения в сеть не делается.
 */
final readonly class DeepSeekLlmProvider implements LlmProviderInterface
{
    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param string $apiKey Ключ API; пустой — источник отключён
     * @param string $baseUrl Адрес API, например https://api.deepseek.com
     * @param string $model Модель этого источника, например deepseek-chat
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $apiKey,
        private string $baseUrl,
        private string $model,
    ) {
    }

    /**
     * Имя источника.
     *
     * @return string "deepseek"
     */
    #[\Override]
    public function name(): string
    {
        return 'deepseek';
    }

    /**
     * Модели DeepSeek называются «deepseek-...».
     *
     * @param string $model Имя модели
     * @return bool true, если это модель DeepSeek
     */
    #[\Override]
    public function supports(string $model): bool
    {
        return str_starts_with($model, 'deepseek');
    }

    /**
     * Просит DeepSeek написать ответ.
     *
     * @param LlmRequest $request Запрос с сообщениями (модель берётся из настройки источника)
     * @return LlmResponse Текст и общее число токенов
     * @throws LlmUnavailableException Если ключа нет, сеть недоступна, сервер ответил ошибкой или ответ пуст
     */
    #[\Override]
    public function complete(LlmRequest $request): LlmResponse
    {
        if ($this->apiKey === '') {
            throw new LlmUnavailableException('Ключ DeepSeek не задан');
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->baseUrl, '/') . '/chat/completions', [
                'headers' => ['Authorization' => 'Bearer ' . $this->apiKey],
                'json' => [
                    'model' => $this->model,
                    'stream' => false,
                    'temperature' => 0.7,
                    'messages' => [
                        ['role' => 'system', 'content' => $request->systemPrompt],
                        ['role' => 'user', 'content' => $request->userPrompt],
                    ],
                ],
                'timeout' => $request->timeoutSeconds,
            ]);
            if ($response->getStatusCode() >= 400) {
                throw new LlmUnavailableException(sprintf('DeepSeek ответил кодом %d', $response->getStatusCode()));
            }
            $answer = $response->toArray();
        } catch (TransportExceptionInterface | DecodingExceptionInterface $failure) {
            throw new LlmUnavailableException('DeepSeek недоступен', 0, $failure);
        }

        $choices = $answer['choices'] ?? null;
        $firstChoice = is_array($choices) ? ($choices[0] ?? null) : null;
        $message = is_array($firstChoice) ? ($firstChoice['message'] ?? null) : null;
        $content = is_array($message) ? ($message['content'] ?? null) : null;
        if (!is_string($content) || trim($content) === '') {
            throw new LlmUnavailableException('DeepSeek вернул пустой ответ');
        }

        $usage = $answer['usage'] ?? null;
        $totalTokens = is_array($usage) && is_int($usage['total_tokens'] ?? null) ? $usage['total_tokens'] : 0;

        return new LlmResponse(trim($content), $totalTokens, $this->name());
    }
}
