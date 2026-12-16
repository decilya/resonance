<?php

declare(strict_types=1);

namespace App\Shared\UI\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Ограничивает частоту обращений к API: 60 запросов в минуту суммарно на токен и 10 в минуту
 * на методы подключения hh.ru (TZ 10). Работает после проверки токена: ключ ограничения — хэш токена.
 */
#[AsEventListener(event: 'kernel.request', method: 'onRequest', priority: 5)]
final class ApiRateLimitListener
{
    /** Путь методов подключения hh.ru, у которых свой строгий предел. */
    private const CONNECT_PATH_PREFIX = '/api/v1/hh/connect';

    /**
     * @param RateLimiterFactory $apiGlobalLimiter Общий предел на токен
     * @param RateLimiterFactory $apiConnectLimiter Предел на методы подключения
     */
    public function __construct(
        private readonly RateLimiterFactory $apiGlobalLimiter,
        private readonly RateLimiterFactory $apiConnectLimiter,
    ) {
    }

    /**
     * Берёт токены из ограничителей; при превышении отвечает 429 с Retry-After.
     *
     * @param RequestEvent $event Событие входящего запроса
     * @return void
     */
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!str_starts_with($path, ApiAuthenticationListener::API_PREFIX) || $request->isMethod('OPTIONS') || $path === '/api/v1/health') {
            return;
        }

        $limiterKey = hash('sha256', (string) $request->headers->get('Authorization'));
        $limiters = [$this->apiGlobalLimiter->create($limiterKey)];
        if (str_starts_with($path, self::CONNECT_PATH_PREFIX)) {
            $limiters[] = $this->apiConnectLimiter->create($limiterKey);
        }

        foreach ($limiters as $limiter) {
            $limit = $limiter->consume(1);
            if (!$limit->isAccepted()) {
                $response = ApiErrorResponse::create(429, 'rate_limited', 'Слишком много запросов, попробуйте позже');
                $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));
                $event->setResponse($response);

                return;
            }
        }
    }
}
