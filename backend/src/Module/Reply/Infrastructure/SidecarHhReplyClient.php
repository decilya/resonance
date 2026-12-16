<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Reply\Application\HhReplyClientInterface;
use App\Module\Reply\Application\HhReplyOutcome;
use App\Module\Reply\Application\HhReplyRequest;
use App\Module\Reply\Application\HhReplyStatus;
use App\Shared\Domain\CircuitBreakerInterface;
use JsonException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Клиент вспомогательного браузерного процесса (Playwright) для отправки откликов.
 *
 * Контракт: POST {sidecar}/replies/send с {storageState, vacancyUrl, letterText, hhResumeId},
 * ответ {status: sent|duplicate|limit|captcha|auth_expired|error, negotiationId?, message?}
 * (схема — docs/schemas/sidecar/send-reply.schema.json). Сбои сети и процесса не бросают
 * исключений, а возвращаются временной неудачей и учитываются предохранителем (TZ 13).
 */
final class SidecarHhReplyClient implements HhReplyClientInterface
{
    /** Имя источника в предохранителе. */
    private const BREAKER_SERVICE = 'playwright-sidecar';

    /** Таймаут обычного запроса к процессу, секунд (TZ 13). */
    private const REQUEST_TIMEOUT_SECONDS = 30;

    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param CircuitBreakerInterface $circuitBreaker Предохранитель процесса (5 отказов за 60 с закрывают на 60 с)
     * @param string $sidecarBaseUrl Адрес процесса, например http://playwright:3001
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CircuitBreakerInterface $circuitBreaker,
        private readonly string $sidecarBaseUrl,
    ) {
    }

    /**
     * Отправляет отклик через браузерный процесс.
     *
     * @param HhReplyRequest $request Данные входа, вакансия, письмо
     * @return HhReplyOutcome Исход; сетевые сбои — TemporaryFailure
     */
    #[\Override]
    public function send(HhReplyRequest $request): HhReplyOutcome
    {
        if (!$this->circuitBreaker->allows(self::BREAKER_SERVICE)) {
            return new HhReplyOutcome(HhReplyStatus::TemporaryFailure, null, 'Предохранитель браузерного процесса закрыт');
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->sidecarBaseUrl, '/') . '/replies/send', [
                'json' => [
                    'storageState' => $request->storageState,
                    'vacancyUrl' => $request->vacancyUrl,
                    'letterText' => $request->letterText,
                    'hhResumeId' => $request->hhResumeId,
                ],
                'timeout' => self::REQUEST_TIMEOUT_SECONDS,
            ]);
            if ($response->getStatusCode() >= 500) {
                $this->circuitBreaker->recordFailure(self::BREAKER_SERVICE);

                return new HhReplyOutcome(HhReplyStatus::TemporaryFailure, null, sprintf('Браузерный процесс ответил кодом %d', $response->getStatusCode()));
            }
            $sidecarAnswer = $response->toArray(false);
        } catch (TransportException | JsonException $failure) {
            $this->circuitBreaker->recordFailure(self::BREAKER_SERVICE);

            return new HhReplyOutcome(HhReplyStatus::TemporaryFailure, null, 'Браузерный процесс недоступен (' . $failure::class . ')');
        }

        $this->circuitBreaker->recordSuccess(self::BREAKER_SERVICE);

        $negotiationId = $sidecarAnswer['negotiationId'] ?? null;
        $message = $sidecarAnswer['message'] ?? '';

        return new HhReplyOutcome(
            $this->statusFrom($sidecarAnswer['status'] ?? null),
            is_string($negotiationId) ? $negotiationId : null,
            is_string($message) ? $message : '',
        );
    }

    /**
     * Переводит статус из ответа процесса во внутренний исход; неизвестное считается временной неудачей.
     *
     * @param mixed $sidecarStatus Значение поля status из ответа
     * @return HhReplyStatus Исход
     */
    private function statusFrom(mixed $sidecarStatus): HhReplyStatus
    {
        return match ($sidecarStatus) {
            'sent' => HhReplyStatus::Sent,
            'duplicate' => HhReplyStatus::Duplicate,
            'limit' => HhReplyStatus::LimitReached,
            'captcha' => HhReplyStatus::Captcha,
            'auth_expired' => HhReplyStatus::AuthExpired,
            default => HhReplyStatus::TemporaryFailure,
        };
    }
}
