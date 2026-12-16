<?php

declare(strict_types=1);

namespace App\Module\Message\Infrastructure;

use App\Module\Message\Application\NegotiationFetchResult;
use App\Module\Message\Application\NegotiationMessage;
use App\Module\Message\Application\NegotiationsGatewayInterface;
use App\Module\Message\Domain\MessageSender;
use App\Shared\Domain\CircuitBreakerInterface;
use DateTimeImmutable;
use JsonException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Клиент переписки вспомогательного браузерного процесса.
 *
 * Контракт: POST {sidecar}/negotiations/messages с {storageState, hhNegotiationId},
 * ответ {status, messages[]} (схема — docs/schemas/sidecar/negotiation-messages.schema.json).
 * Сбои не бросают исключений: возвращается статус, а предохранитель учитывает отказы.
 */
final class SidecarNegotiationsClient implements NegotiationsGatewayInterface
{
    /** Имя источника в предохранителе (общий с отправкой откликов: это один и тот же процесс). */
    private const BREAKER_SERVICE = 'playwright-sidecar';

    /** Таймаут обычного запроса к процессу, секунд (TZ 13). */
    private const REQUEST_TIMEOUT_SECONDS = 30;

    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param CircuitBreakerInterface $circuitBreaker Предохранитель процесса
     * @param string $sidecarBaseUrl Адрес процесса, например http://playwright:3001
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CircuitBreakerInterface $circuitBreaker,
        private readonly string $sidecarBaseUrl,
    ) {
    }

    /**
     * Загружает сообщения переписки.
     *
     * @param string $storageState Состояние браузера владельца
     * @param string $hhNegotiationId Номер переписки на hh.ru
     * @return NegotiationFetchResult Сообщения либо причина неудачи
     */
    #[\Override]
    public function fetchMessages(string $storageState, string $hhNegotiationId): NegotiationFetchResult
    {
        if (!$this->circuitBreaker->allows(self::BREAKER_SERVICE)) {
            return NegotiationFetchResult::temporaryFailure('Предохранитель браузерного процесса закрыт');
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->sidecarBaseUrl, '/') . '/negotiations/messages', [
                'json' => ['storageState' => $storageState, 'hhNegotiationId' => $hhNegotiationId],
                'timeout' => self::REQUEST_TIMEOUT_SECONDS,
            ]);
            if ($response->getStatusCode() >= 500) {
                $this->circuitBreaker->recordFailure(self::BREAKER_SERVICE);

                return NegotiationFetchResult::temporaryFailure(sprintf('Браузерный процесс ответил кодом %d', $response->getStatusCode()));
            }
            $sidecarAnswer = $response->toArray(false);
        } catch (TransportException | JsonException $failure) {
            $this->circuitBreaker->recordFailure(self::BREAKER_SERVICE);

            return NegotiationFetchResult::temporaryFailure('Браузерный процесс недоступен (' . $failure::class . ')');
        }
        $this->circuitBreaker->recordSuccess(self::BREAKER_SERVICE);

        return match ($sidecarAnswer['status'] ?? null) {
            'ok' => NegotiationFetchResult::ok($this->parseMessages($sidecarAnswer['messages'] ?? [])),
            'auth_expired' => NegotiationFetchResult::authExpired(),
            'captcha' => NegotiationFetchResult::captcha(),
            default => NegotiationFetchResult::temporaryFailure('Браузерный процесс вернул ошибку'),
        };
    }

    /**
     * Разбирает массив сообщений из ответа; записи неожиданной формы пропускаются.
     *
     * @param mixed $rawMessages Поле messages ответа
     * @return list<NegotiationMessage> Сообщения
     */
    private function parseMessages(mixed $rawMessages): array
    {
        if (!is_array($rawMessages)) {
            return [];
        }

        $messages = [];
        foreach ($rawMessages as $rawMessage) {
            if (!is_array($rawMessage)) {
                continue;
            }
            $sender = is_string($rawMessage['from'] ?? null) ? MessageSender::tryFrom($rawMessage['from']) : null;
            $id = $rawMessage['id'] ?? null;
            $text = $rawMessage['text'] ?? null;
            $receivedAt = $rawMessage['receivedAt'] ?? null;
            if ($sender === null || !is_string($id) || !is_string($text) || !is_string($receivedAt)) {
                continue;
            }
            $messages[] = new NegotiationMessage($id, $sender, $text, new DateTimeImmutable($receivedAt));
        }

        return $messages;
    }
}
