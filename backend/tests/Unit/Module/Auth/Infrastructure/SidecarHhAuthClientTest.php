<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\Infrastructure;

use App\Module\Auth\Application\AuthStartStatus;
use App\Module\Auth\Application\AuthVerifyStatus;
use App\Module\Auth\Application\SessionCheckOutcome;
use App\Module\Auth\Domain\ContactType;
use App\Module\Auth\Infrastructure\SidecarHhAuthClient;
use App\Shared\Infrastructure\Sidecar\SidecarHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tests\Support\InMemoryCircuitBreaker;

/**
 * Тесты клиента входа браузерного процесса: форма запросов и перевод ответов в исходы.
 */
final class SidecarHhAuthClientTest extends TestCase
{
    /**
     * Запрос кода: адрес, тело и разбор состояния входа.
     *
     * @return void
     */
    public function testRequestCodeSendsContactAndReturnsLoginState(): void
    {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            self::assertSame('http://playwright:3001/auth/start', $url);
            self::assertIsString($options['body']);
            self::assertEquals(['contactType' => 'phone', 'contactValue' => '+79990000000'], json_decode($options['body'], true, 512, JSON_THROW_ON_ERROR));

            return new MockResponse(json_encode(['status' => 'code_sent', 'loginState' => 'opaque-state'], JSON_THROW_ON_ERROR));
        });

        $outcome = $this->client($httpClient)->requestCode(ContactType::Phone, '+79990000000');

        self::assertSame(AuthStartStatus::CodeSent, $outcome->status);
        self::assertSame('opaque-state', $outcome->loginState);
    }

    /**
     * Подтверждение кода: успех с данными браузера и сроком; неверный код; капча.
     *
     * @return void
     */
    public function testSubmitCodeMapsOutcomes(): void
    {
        $connected = $this->client(new MockHttpClient(new MockResponse(json_encode([
            'status' => 'connected',
            'storageState' => '{"cookies":[]}',
            'expiresAt' => '2027-01-15T00:00:00+00:00',
        ], JSON_THROW_ON_ERROR))))->submitCode(ContactType::Phone, '+7999', 'state', '123456');
        self::assertSame(AuthVerifyStatus::Connected, $connected->status);
        self::assertSame('{"cookies":[]}', $connected->storageState);
        self::assertSame('2027-01-15T00:00:00+00:00', $connected->expiresAt?->format(DATE_ATOM));

        $invalid = $this->client(new MockHttpClient(new MockResponse('{"status":"invalid_code"}')))->submitCode(ContactType::Phone, '+7999', 'state', '000000');
        self::assertSame(AuthVerifyStatus::InvalidCode, $invalid->status);

        $captcha = $this->client(new MockHttpClient(new MockResponse('{"status":"captcha"}')))->submitCode(ContactType::Phone, '+7999', 'state', '000000');
        self::assertSame(AuthVerifyStatus::Captcha, $captcha->status);
    }

    /**
     * «Подключено» без данных браузера — сбой процесса, а не успех.
     *
     * @return void
     */
    public function testConnectedWithoutStorageStateIsUnavailable(): void
    {
        $outcome = $this->client(new MockHttpClient(new MockResponse('{"status":"connected"}')))->submitCode(ContactType::Phone, '+7999', 'state', '123456');

        self::assertSame(AuthVerifyStatus::Unavailable, $outcome->status);
    }

    /**
     * Пробный запрос: рабочий вход, устаревший вход и сбой процесса.
     *
     * @return void
     */
    public function testCheckSessionMapsOutcomes(): void
    {
        self::assertSame(SessionCheckOutcome::Valid, $this->client(new MockHttpClient(new MockResponse('{"status":"ok"}')))->checkSession('{}'));
        self::assertSame(SessionCheckOutcome::Expired, $this->client(new MockHttpClient(new MockResponse('{"status":"auth_expired"}')))->checkSession('{}'));
        self::assertSame(SessionCheckOutcome::Unavailable, $this->client(new MockHttpClient(new MockResponse('', ['http_code' => 502])))->checkSession('{}'));
    }

    /**
     * Закрытый предохранитель: в сеть не ходим, исход — «недоступно».
     *
     * @return void
     */
    public function testOpenCircuitMeansUnavailableWithoutNetwork(): void
    {
        $breaker = new InMemoryCircuitBreaker();
        $breaker->openServices = ['playwright-sidecar'];
        $requestCount = 0;
        $httpClient = new MockHttpClient(function () use (&$requestCount): MockResponse {
            ++$requestCount;

            return new MockResponse('{}');
        });

        $outcome = (new SidecarHhAuthClient(new SidecarHttpClient($httpClient, $breaker, 'http://playwright:3001')))->requestCode(ContactType::Phone, '+7999');

        self::assertSame(AuthStartStatus::Unavailable, $outcome->status);
        self::assertSame(0, $requestCount);
    }

    /**
     * Создаёт клиента с подменённой сетью.
     *
     * @param MockHttpClient $httpClient HTTP-клиент с заготовленными ответами
     * @return SidecarHhAuthClient Клиент
     */
    private function client(MockHttpClient $httpClient): SidecarHhAuthClient
    {
        return new SidecarHhAuthClient(new SidecarHttpClient($httpClient, new InMemoryCircuitBreaker(), 'http://playwright:3001'));
    }
}
