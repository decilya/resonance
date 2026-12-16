<?php

declare(strict_types=1);

namespace App\Shared\UI\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Разрешает обращения к API только с адреса интерфейса из FRONTEND_ORIGIN (TZ 10).
 * Предварительный запрос браузера (OPTIONS) отвечается до маршрутизации.
 */
final class CorsListener
{
    /**
     * @param string $frontendOrigin Разрешённый адрес интерфейса, например http://localhost:5173
     */
    public function __construct(#[Autowire('%env(FRONTEND_ORIGIN)%')] private readonly string $frontendOrigin)
    {
    }

    /**
     * Отвечает на предварительный запрос с разрешённого адреса.
     *
     * @param RequestEvent $event Событие входящего запроса
     * @return void
     */
    #[AsEventListener(event: 'kernel.request', priority: 40)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$request->isMethod('OPTIONS') || !$this->isAllowedOrigin($request->headers->get('Origin'))) {
            return;
        }

        $response = new Response(status: 204);
        $this->addCorsHeaders($response);
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Authorization, Content-Type');
        $response->headers->set('Access-Control-Max-Age', '600');
        $event->setResponse($response);
    }

    /**
     * Добавляет заголовок разрешения к ответам для разрешённого адреса.
     *
     * @param ResponseEvent $event Событие готового ответа
     * @return void
     */
    #[AsEventListener(event: 'kernel.response')]
    public function onResponse(ResponseEvent $event): void
    {
        if ($this->isAllowedOrigin($event->getRequest()->headers->get('Origin'))) {
            $this->addCorsHeaders($event->getResponse());
        }
    }

    /**
     * Проверяет, что адрес источника запроса — адрес интерфейса.
     *
     * @param string|null $origin Заголовок Origin; null, если его нет
     * @return bool true, если источник разрешён
     */
    private function isAllowedOrigin(?string $origin): bool
    {
        return $origin !== null && $this->frontendOrigin !== '' && $origin === $this->frontendOrigin;
    }

    /**
     * Ставит заголовки CORS на ответ.
     *
     * @param Response $response Ответ
     * @return void
     */
    private function addCorsHeaders(Response $response): void
    {
        $response->headers->set('Access-Control-Allow-Origin', $this->frontendOrigin);
        $response->headers->set('Vary', 'Origin');
    }
}
