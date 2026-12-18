<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Sidecar;

use App\Shared\Domain\CircuitBreakerInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Обращение к браузерному процессу (TZ 13): POST с JSON, предохранитель «пять отказов за минуту закрывают на минуту»,
 * ответ кодом 5xx или обрыв считаются отказом процесса. Общее для всех клиентов процесса (вход, отклик, переписка, резюме):
 * сопоставление ответа со своими статусами каждый клиент делает сам.
 */
final class SidecarHttpClient
{
    private const BREAKER_SERVICE = 'playwright-sidecar';

    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param CircuitBreakerInterface $circuitBreaker Предохранитель браузерного процесса
     * @param string $sidecarBaseUrl Адрес процесса, например http://playwright:3001
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CircuitBreakerInterface $circuitBreaker,
        private readonly string $sidecarBaseUrl,
    ) {
    }

    /**
     * Отправляет запрос методу процесса.
     *
     * @param string $path Метод, например /replies/send
     * @param array<string, mixed> $json Тело запроса
     * @param int $timeoutSeconds Таймаут запроса, секунд (обычный 30, вход 60)
     * @return SidecarReply Ответ процесса либо причина недоступности
     */
    public function post(string $path, array $json, int $timeoutSeconds): SidecarReply
    {
        if (!$this->circuitBreaker->allows(self::BREAKER_SERVICE)) {
            return SidecarReply::unreachable('Предохранитель браузерного процесса закрыт');
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->sidecarBaseUrl, '/') . $path, ['json' => $json, 'timeout' => $timeoutSeconds]);
            if ($response->getStatusCode() >= 500) {
                $this->circuitBreaker->recordFailure(self::BREAKER_SERVICE);

                return SidecarReply::unreachable(sprintf('Браузерный процесс ответил кодом %d', $response->getStatusCode()));
            }
            $body = $response->toArray(false);
        } catch (TransportExceptionInterface | DecodingExceptionInterface $failure) {
            $this->circuitBreaker->recordFailure(self::BREAKER_SERVICE);

            return SidecarReply::unreachable('Браузерный процесс недоступен (' . $failure::class . ')');
        }
        $this->circuitBreaker->recordSuccess(self::BREAKER_SERVICE);

        return SidecarReply::answered($body);
    }
}
