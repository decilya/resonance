<?php

declare(strict_types=1);

namespace App\Module\Message\Infrastructure;

use App\Module\Message\Application\AiMessageClassifierInterface;
use App\Module\Message\Domain\MessageType;
use JsonException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Определение типа сообщения работодателя локальной моделью через Ollama.
 * Форма ответа задаётся схемой с перечислением допустимых типов.
 * Любой сбой (сеть, форма, неизвестный тип) даёт «прочее»: сообщение не должно теряться.
 */
final class OllamaAiMessageClassifier implements AiMessageClassifierInterface
{
    /** Таймаут запроса к модели, секунд. */
    private const TIMEOUT_SECONDS = 30;

    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param string $ollamaBaseUrl Адрес Ollama
     * @param string $model Модель (7B)
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $ollamaBaseUrl,
        private readonly string $model,
    ) {
    }

    /**
     * Просит модель определить тип сообщения.
     *
     * @param string $messageText Текст сообщения
     * @return MessageType Тип; «прочее» при любом сбое
     */
    #[\Override]
    public function classify(string $messageText): MessageType
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->ollamaBaseUrl, '/') . '/api/chat', [
                'json' => [
                    'model' => $this->model,
                    'stream' => false,
                    'options' => ['temperature' => 0],
                    'format' => [
                        'type' => 'object',
                        'properties' => ['type' => ['type' => 'string', 'enum' => array_map(static fn (MessageType $type): string => $type->value, MessageType::cases())]],
                        'required' => ['type'],
                    ],
                    'messages' => [
                        ['role' => 'system', 'content' => 'Определи тип сообщения работодателя соискателю: invitation (приглашение), question (вопрос), survey (анкета), rejection (отказ), test (тестовое задание), other (иное, если не уверен). Ответ — JSON.'],
                        ['role' => 'user', 'content' => $messageText],
                    ],
                ],
                'timeout' => self::TIMEOUT_SECONDS,
            ]);
            $answer = $response->getStatusCode() >= 400 ? [] : $response->toArray();
            $message = $answer['message'] ?? null;
            $content = is_array($message) ? ($message['content'] ?? null) : null;
            $parsed = is_string($content) ? json_decode($content, true, 8, JSON_THROW_ON_ERROR) : null;
        } catch (TransportException | JsonException) {
            return MessageType::Other;
        }

        $typeName = is_array($parsed) ? ($parsed['type'] ?? null) : null;

        return is_string($typeName) ? (MessageType::tryFrom($typeName) ?? MessageType::Other) : MessageType::Other;
    }
}
