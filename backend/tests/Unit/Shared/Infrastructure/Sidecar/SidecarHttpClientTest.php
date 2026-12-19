<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Infrastructure\Sidecar;

use App\Shared\Infrastructure\Sidecar\SidecarHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tests\Support\InMemoryCircuitBreaker;

/**
 * Контракт «не бросает»: любой сбой обращения к браузерному процессу возвращается ответом «недоступен»,
 * потому что от этого зависит возврат места в суточном окне откликов.
 */
final class SidecarHttpClientTest extends TestCase
{
    private InMemoryCircuitBreaker $breaker;

    /**
     * Готовит предохранитель.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->breaker = new InMemoryCircuitBreaker();
    }

    /**
     * Обрыв соединения даёт «недоступен» и учитывается как отказ.
     *
     * @return void
     */
    public function testTransportFailureIsUnreachableNotException(): void
    {
        $reply = $this->client(new MockHttpClient(static fn (): never => throw new TransportException('connection reset')))->post('/x', [], 5);

        self::assertFalse($reply->reached);
        self::assertSame(1, $this->breaker->failures['playwright-sidecar']);
    }

    /**
     * Ответ 5xx даёт «недоступен» и учитывается как отказ.
     *
     * @return void
     */
    public function testServerErrorIsUnreachable(): void
    {
        $reply = $this->client(new MockHttpClient(new MockResponse('', ['http_code' => 503])))->post('/x', [], 5);

        self::assertFalse($reply->reached);
        self::assertSame(1, $this->breaker->failures['playwright-sidecar']);
    }

    /**
     * Тело не JSON даёт «недоступен» и учитывается как отказ.
     *
     * @return void
     */
    public function testUnparsableBodyIsUnreachable(): void
    {
        $reply = $this->client(new MockHttpClient(new MockResponse('<html>oops</html>')))->post('/x', [], 5);

        self::assertFalse($reply->reached);
        self::assertSame(1, $this->breaker->failures['playwright-sidecar']);
    }

    /**
     * Успешный разбор: тело доступно, успех записан.
     *
     * @return void
     */
    public function testAnswerIsReturnedAndRecorded(): void
    {
        $reply = $this->client(new MockHttpClient(new MockResponse('{"status":"sent"}')))->post('/x', [], 5);

        self::assertTrue($reply->reached);
        self::assertSame(['status' => 'sent'], $reply->body);
        self::assertSame(1, $this->breaker->successes['playwright-sidecar']);
    }

    /**
     * Собирает клиент с заданным HTTP-клиентом.
     *
     * @param MockHttpClient $httpClient Подставной HTTP-клиент
     * @return SidecarHttpClient Клиент процесса
     */
    private function client(MockHttpClient $httpClient): SidecarHttpClient
    {
        return new SidecarHttpClient($httpClient, $this->breaker, 'http://playwright:3001');
    }
}
