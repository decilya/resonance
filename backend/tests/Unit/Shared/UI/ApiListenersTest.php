<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\UI;

use App\Shared\UI\Http\ApiAuthenticationListener;
use App\Shared\UI\Http\ApiExceptionListener;
use App\Shared\UI\Http\ApiRateLimitListener;
use App\Shared\UI\Http\CorsListener;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Тесты сквозных слушателей API (TZ 10): токен доступа, единая форма ошибок, разрешённый адрес интерфейса,
 * ограничение частоты обращений.
 */
final class ApiListenersTest extends TestCase
{
    private const string TOKEN = 'secret-token-123';

    private const string FRONTEND_ORIGIN = 'http://localhost:5173';

    /**
     * Без заголовка Authorization защищённый метод отвечает 401 в единой форме ошибки.
     *
     * @return void
     */
    public function testMissingTokenIsRejected(): void
    {
        $event = $this->requestEvent(Request::create('/api/v1/dashboard/stats'));

        (new ApiAuthenticationListener(self::TOKEN))->onRequest($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(401, $response->getStatusCode());
        self::assertSame('unauthorized', $this->errorCode($response));
    }

    /**
     * Неверный токен отвергается, верный пропускается без ответа слушателя.
     *
     * @return void
     */
    public function testWrongTokenRejectedAndCorrectPasses(): void
    {
        $listener = new ApiAuthenticationListener(self::TOKEN);

        $wrong = $this->requestEvent(Request::create('/api/v1/agent/status', 'GET', server: ['HTTP_AUTHORIZATION' => 'Bearer nope']));
        $listener->onRequest($wrong);
        self::assertSame(401, $wrong->getResponse()?->getStatusCode());

        $correct = $this->requestEvent(Request::create('/api/v1/agent/status', 'GET', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN]));
        $listener->onRequest($correct);
        self::assertNull($correct->getResponse());
    }

    /**
     * Проверка живости и предварительные запросы браузера (OPTIONS) токена не требуют.
     *
     * @return void
     */
    public function testHealthAndPreflightAreOpen(): void
    {
        $listener = new ApiAuthenticationListener(self::TOKEN);

        $health = $this->requestEvent(Request::create('/api/v1/health'));
        $preflight = $this->requestEvent(Request::create('/api/v1/vacancies', 'OPTIONS'));
        $listener->onRequest($health);
        $listener->onRequest($preflight);

        self::assertNull($health->getResponse());
        self::assertNull($preflight->getResponse());
    }

    /**
     * Пустой токен в настройках не открывает API всем: любые запросы отвергаются.
     *
     * @return void
     */
    public function testEmptyConfiguredTokenRejectsEverything(): void
    {
        $event = $this->requestEvent(Request::create('/api/v1/agent/status', 'GET', server: ['HTTP_AUTHORIZATION' => 'Bearer ']));

        (new ApiAuthenticationListener(''))->onRequest($event);

        self::assertSame(401, $event->getResponse()?->getStatusCode());
    }

    /**
     * Разрешён только адрес интерфейса из FRONTEND_ORIGIN: ему отдаются заголовки CORS, чужому — нет.
     *
     * @return void
     */
    public function testCorsAllowsOnlyConfiguredOrigin(): void
    {
        $listener = new CorsListener(self::FRONTEND_ORIGIN);

        $allowedResponse = new Response();
        $listener->onResponse($this->responseEvent(Request::create('/api/v1/vacancies', server: ['HTTP_ORIGIN' => self::FRONTEND_ORIGIN]), $allowedResponse));
        $foreignResponse = new Response();
        $listener->onResponse($this->responseEvent(Request::create('/api/v1/vacancies', server: ['HTTP_ORIGIN' => 'http://evil.example']), $foreignResponse));

        self::assertSame(self::FRONTEND_ORIGIN, $allowedResponse->headers->get('Access-Control-Allow-Origin'));
        self::assertFalse($foreignResponse->headers->has('Access-Control-Allow-Origin'));
    }

    /**
     * Предварительный запрос с разрешённого адреса получает ответ 204 с перечнем методов и заголовков.
     *
     * @return void
     */
    public function testPreflightFromAllowedOriginAnswers204(): void
    {
        $event = $this->requestEvent(Request::create('/api/v1/vacancies', 'OPTIONS', server: ['HTTP_ORIGIN' => self::FRONTEND_ORIGIN]));

        (new CorsListener(self::FRONTEND_ORIGIN))->onRequest($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(204, $response->getStatusCode());
        self::assertStringContainsString('Authorization', (string) $response->headers->get('Access-Control-Allow-Headers'));
    }

    /**
     * Ошибки проверки данных запроса превращаются в 422 с перечнем нарушений.
     *
     * @return void
     */
    public function testValidationFailureBecomes422WithDetails(): void
    {
        $violations = new ConstraintViolationList([new ConstraintViolation('Не должно быть пустым', null, [], null, 'code', '')]);
        $event = $this->exceptionEvent(new UnprocessableEntityHttpException('Unprocessable', new ValidationFailedException(null, $violations)));

        (new ApiExceptionListener(new NullLogger()))->onException($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(422, $response->getStatusCode());
        self::assertSame('validation_failed', $this->errorCode($response));
        self::assertStringContainsString('Не должно быть пустым', (string) $response->getContent());
    }

    /**
     * Отсутствующая сущность — 404; неожиданное исключение — 500 без утечки подробностей.
     *
     * @return void
     */
    public function testNotFoundAndInternalErrors(): void
    {
        $listener = new ApiExceptionListener(new NullLogger());

        $notFound = $this->exceptionEvent(new OutOfBoundsException('Вакансия не найдена'));
        $listener->onException($notFound);
        self::assertSame(404, $notFound->getResponse()?->getStatusCode());
        self::assertSame('not_found', $this->errorCode($notFound->getResponse()));

        $internal = $this->exceptionEvent(new RuntimeException('пароль к базе: hunter2'));
        $listener->onException($internal);
        $internalResponse = $internal->getResponse();
        self::assertNotNull($internalResponse);
        self::assertSame(500, $internalResponse->getStatusCode());
        self::assertStringNotContainsString('hunter2', (string) $internalResponse->getContent());
    }

    /**
     * Превышение общего предела отвечает 429 с заголовком Retry-After.
     *
     * @return void
     */
    public function testGlobalRateLimitReturns429(): void
    {
        $listener = $this->createRateLimitListener(globalLimit: 2, connectLimit: 10);
        $request = Request::create('/api/v1/agent/status', 'GET', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN]);

        $first = $this->requestEvent($request);
        $second = $this->requestEvent($request);
        $third = $this->requestEvent($request);
        $listener->onRequest($first);
        $listener->onRequest($second);
        $listener->onRequest($third);

        self::assertNull($first->getResponse());
        self::assertNull($second->getResponse());
        $limited = $third->getResponse();
        self::assertNotNull($limited);
        self::assertSame(429, $limited->getStatusCode());
        self::assertTrue($limited->headers->has('Retry-After'));
        self::assertSame('rate_limited', $this->errorCode($third->getResponse()));
    }

    /**
     * На методы подключения hh.ru действует отдельный, более строгий предел.
     *
     * @return void
     */
    public function testConnectEndpointsHaveOwnStricterLimit(): void
    {
        $listener = $this->createRateLimitListener(globalLimit: 100, connectLimit: 1);
        $request = Request::create('/api/v1/hh/connect/start', 'POST', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN]);

        $first = $this->requestEvent($request);
        $second = $this->requestEvent($request);
        $listener->onRequest($first);
        $listener->onRequest($second);

        self::assertNull($first->getResponse());
        self::assertSame(429, $second->getResponse()?->getStatusCode());
    }

    /**
     * Создаёт слушатель предела частоты с заданными пределами в памяти.
     *
     * @param int $globalLimit Общий предел в минуту
     * @param int $connectLimit Предел на методы подключения в минуту
     * @return ApiRateLimitListener Слушатель
     */
    private function createRateLimitListener(int $globalLimit, int $connectLimit): ApiRateLimitListener
    {
        return new ApiRateLimitListener(
            new RateLimiterFactory(['id' => 'g', 'policy' => 'sliding_window', 'limit' => $globalLimit, 'interval' => '1 minute'], new InMemoryStorage()),
            new RateLimiterFactory(['id' => 'c', 'policy' => 'sliding_window', 'limit' => $connectLimit, 'interval' => '1 minute'], new InMemoryStorage()),
        );
    }

    /**
     * Событие входящего запроса.
     *
     * @param Request $request Запрос
     * @return RequestEvent Событие
     */
    private function requestEvent(Request $request): RequestEvent
    {
        return new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
    }

    /**
     * Событие готового ответа.
     *
     * @param Request $request Запрос
     * @param Response $response Ответ
     * @return ResponseEvent Событие
     */
    private function responseEvent(Request $request, Response $response): ResponseEvent
    {
        return new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response);
    }

    /**
     * Событие исключения.
     *
     * @param \Throwable $failure Исключение
     * @return ExceptionEvent Событие
     */
    private function exceptionEvent(\Throwable $failure): ExceptionEvent
    {
        return new ExceptionEvent(self::createStub(HttpKernelInterface::class), Request::create('/api/v1/x'), HttpKernelInterface::MAIN_REQUEST, $failure);
    }

    /**
     * Достаёт код ошибки из ответа единой формы {error: {code, message}}.
     *
     * @param Response|null $response Ответ
     * @return string Код ошибки
     */
    private function errorCode(?Response $response): string
    {
        self::assertNotNull($response);
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsArray($body['error'] ?? null);
        self::assertIsString($body['error']['code'] ?? null);

        return $body['error']['code'];
    }
}
