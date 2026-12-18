<?php

declare(strict_types=1);

namespace App\Shared\UI\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Доступ к API по токену из окружения в заголовке Authorization: Bearer (TZ 10).
 * Открыты только проверка живости и предварительные запросы браузера (OPTIONS).
 * Пустой токен в настройках не открывает API: все запросы отвергаются.
 */
#[AsEventListener(event: 'kernel.request', method: 'onRequest', priority: 10)]
final class ApiAuthenticationListener
{
    /** Префикс путей API. */
    public const string API_PREFIX = '/api/v1/';

    /** Путь проверки живости, открытый без токена. */
    private const string HEALTH_PATH = '/api/v1/health';

    /**
     * @param string $bearerToken Ожидаемый токен доступа
     */
    public function __construct(#[Autowire('%env(API_BEARER_TOKEN)%')] private readonly string $bearerToken)
    {
    }

    /**
     * Проверяет токен у запросов к API.
     *
     * @param RequestEvent $event Событие входящего запроса
     * @return void
     */
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), self::API_PREFIX) || $request->getPathInfo() === self::HEALTH_PATH || $request->isMethod('OPTIONS')) {
            return;
        }

        $authorization = (string) $request->headers->get('Authorization');
        $givenToken = str_starts_with($authorization, 'Bearer ') ? substr($authorization, 7) : '';
        // hash_equals — сравнение за постоянное время, чтобы токен нельзя было подобрать по времени ответа.
        if ($this->bearerToken === '' || $givenToken === '' || !hash_equals($this->bearerToken, $givenToken)) {
            $event->setResponse(ApiErrorResponse::create(401, 'unauthorized', 'Нужен действительный токен доступа'));
        }
    }
}
