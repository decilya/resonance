<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Ollama;

use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Обращение к локальной модели через POST /api/chat. Общее для писем, отбора вакансий и распознавания сообщений:
 * разбор ответа и перевод всех сетевых и формальных сбоев в одно исключение сделаны здесь один раз.
 */
final readonly class OllamaChatClient
{
    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param string $ollamaBaseUrl Адрес Ollama, например http://ollama:11434
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $ollamaBaseUrl,
    ) {
    }

    /**
     * Отправляет запрос чата и возвращает ответ модели.
     *
     * @param array<string, mixed> $requestBody Тело запроса: модель, сообщения, параметры и при необходимости схема ответа
     * @param int $timeoutSeconds Таймаут запроса, секунд
     * @return OllamaReply Текст ответа и расход токенов
     * @throws OllamaUnavailableException Если Ollama недоступна, ответила ошибкой, не JSON или без текста модели
     */
    public function chat(array $requestBody, int $timeoutSeconds): OllamaReply
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->ollamaBaseUrl, '/') . '/api/chat', ['json' => $requestBody, 'timeout' => $timeoutSeconds]);
            if ($response->getStatusCode() >= 400) {
                throw new OllamaUnavailableException(sprintf('Ollama ответила кодом %d', $response->getStatusCode()));
            }
            $answer = $response->toArray();
        } catch (TransportExceptionInterface | DecodingExceptionInterface $failure) {
            throw new OllamaUnavailableException('Ollama недоступна', 0, $failure);
        }

        $message = $answer['message'] ?? null;
        $content = is_array($message) ? ($message['content'] ?? null) : null;
        if (!is_string($content)) {
            throw new OllamaUnavailableException('Ollama вернула ответ без текста модели');
        }

        return new OllamaReply(
            $content,
            (is_int($answer['prompt_eval_count'] ?? null) ? $answer['prompt_eval_count'] : 0) + (is_int($answer['eval_count'] ?? null) ? $answer['eval_count'] : 0),
        );
    }
}
