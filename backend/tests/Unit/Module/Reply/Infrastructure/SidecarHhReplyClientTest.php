<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Reply\Infrastructure;

use App\Module\Reply\Application\HhReplyRequest;
use App\Module\Reply\Application\HhReplyStatus;
use App\Module\Reply\Infrastructure\SidecarHhReplyClient;
use App\Shared\Infrastructure\Sidecar\SidecarHttpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tests\Support\InMemoryCircuitBreaker;

/**
 * Тесты клиента вспомогательного браузерного процесса (TZ 13): форма запроса и перевод ответов в исходы.
 */
final class SidecarHhReplyClientTest extends TestCase
{
    private const string SIDECAR_URL = 'http://playwright:3001';

    /**
     * Запрос уходит на /replies/send с состоянием браузера, адресом вакансии и письмом.
     *
     * @return void
     */
    public function testRequestShape(): void
    {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame(self::SIDECAR_URL . '/replies/send', $url);
            $requestBody = $options['body'];
            self::assertIsString($requestBody);
            $sentJson = json_decode($requestBody, true, 512, JSON_THROW_ON_ERROR);
            self::assertEquals(
                ['storageState' => '{"cookies":[]}', 'vacancyUrl' => 'https://hh.ru/vacancy/1', 'letterText' => 'Письмо', 'hhResumeId' => '9f3a'],
                $sentJson,
            );

            return new MockResponse(json_encode(['status' => 'sent', 'negotiationId' => 'neg-1'], JSON_THROW_ON_ERROR));
        });

        $outcome = $this->createClient($httpClient)->send($this->request());

        self::assertSame(HhReplyStatus::Sent, $outcome->status);
        self::assertSame('neg-1', $outcome->negotiationId);
    }

    /**
     * Ответы процесса: [статус из ответа, ожидаемый исход].
     *
     * @return iterable<string, array{string, HhReplyStatus}>
     */
    public static function statusMapping(): iterable
    {
        yield 'duplicate' => ['duplicate', HhReplyStatus::Duplicate];
        yield 'limit' => ['limit', HhReplyStatus::LimitReached];
        yield 'captcha' => ['captcha', HhReplyStatus::Captcha];
        yield 'auth_expired' => ['auth_expired', HhReplyStatus::AuthExpired];
        yield 'error' => ['error', HhReplyStatus::TemporaryFailure];
        yield 'неизвестный статус' => ['что-то новое', HhReplyStatus::TemporaryFailure];
    }

    /**
     * Статус из ответа процесса переводится в исход; неизвестное считается временной неудачей.
     *
     * @param string $sidecarStatus Статус в ответе
     * @param HhReplyStatus $expected Ожидаемый исход
     * @return void
     */
    #[DataProvider('statusMapping')]
    public function testStatusMapping(string $sidecarStatus, HhReplyStatus $expected): void
    {
        $httpClient = new MockHttpClient(new MockResponse(json_encode(['status' => $sidecarStatus, 'message' => 'текст'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));

        self::assertSame($expected, $this->createClient($httpClient)->send($this->request())->status);
    }

    /**
     * Отказ процесса (5xx) — временная неудача, а не исключение; предохранитель получает отказ.
     *
     * @return void
     */
    public function testServerErrorIsTemporaryFailureAndRecorded(): void
    {
        $breaker = new InMemoryCircuitBreaker();

        $outcome = $this->createClient(new MockHttpClient(new MockResponse('', ['http_code' => 502])), $breaker)->send($this->request());

        self::assertSame(HhReplyStatus::TemporaryFailure, $outcome->status);
        self::assertSame(1, $breaker->failures['playwright-sidecar']);
    }

    /**
     * Закрытый предохранитель: в сеть не ходим, возвращаем временную неудачу.
     *
     * @return void
     */
    public function testOpenCircuitSkipsNetwork(): void
    {
        $breaker = new InMemoryCircuitBreaker();
        $breaker->openServices = ['playwright-sidecar'];
        $requestCount = 0;
        $httpClient = new MockHttpClient(function () use (&$requestCount): MockResponse {
            ++$requestCount;

            return new MockResponse('{}');
        });

        $outcome = $this->createClient($httpClient, $breaker)->send($this->request());

        self::assertSame(HhReplyStatus::TemporaryFailure, $outcome->status);
        self::assertSame(0, $requestCount);
    }

    /**
     * Успешный ответ сообщает предохранителю об успехе.
     *
     * @return void
     */
    public function testSuccessIsRecordedInBreaker(): void
    {
        $breaker = new InMemoryCircuitBreaker();

        $this->createClient(new MockHttpClient(new MockResponse(json_encode(['status' => 'sent', 'negotiationId' => 'n'], JSON_THROW_ON_ERROR))), $breaker)->send($this->request());

        self::assertSame(1, $breaker->successes['playwright-sidecar']);
    }

    /**
     * Создаёт клиента с подменённой сетью.
     *
     * @param MockHttpClient $httpClient HTTP-клиент с заготовленными ответами
     * @param InMemoryCircuitBreaker|null $breaker Предохранитель; по умолчанию открытый для всех
     * @return SidecarHhReplyClient Клиент для проверки
     */
    private function createClient(MockHttpClient $httpClient, ?InMemoryCircuitBreaker $breaker = null): SidecarHhReplyClient
    {
        return new SidecarHhReplyClient(new SidecarHttpClient($httpClient, $breaker ?? new InMemoryCircuitBreaker(), self::SIDECAR_URL));
    }

    /**
     * Запрос на отклик для проверки.
     *
     * @return HhReplyRequest Запрос
     */
    private function request(): HhReplyRequest
    {
        return new HhReplyRequest('{"cookies":[]}', 'https://hh.ru/vacancy/1', 'Письмо', '9f3a');
    }
}
