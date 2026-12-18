<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Message\Infrastructure;

use App\Module\Message\Application\NegotiationFetchStatus;
use App\Module\Message\Domain\MessageSender;
use App\Module\Message\Infrastructure\SidecarNegotiationsClient;
use App\Shared\Infrastructure\Sidecar\SidecarHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tests\Support\InMemoryCircuitBreaker;

/**
 * Тесты клиента переписки браузерного процесса.
 */
final class SidecarNegotiationsClientTest extends TestCase
{
    /**
     * Сообщения разбираются в объекты: номер, автор, текст, время.
     *
     * @return void
     */
    public function testParsesMessages(): void
    {
        $client = $this->createClient(new MockResponse(json_encode([
            'status' => 'ok',
            'messages' => [
                ['id' => 'm1', 'from' => 'employer', 'text' => 'Здравствуйте', 'receivedAt' => '2026-12-16T10:00:00+03:00'],
                ['id' => 'm2', 'from' => 'applicant', 'text' => 'Моё письмо', 'receivedAt' => '2026-12-16T09:00:00+03:00'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));

        $result = $client->fetchMessages('{"cookies":[]}', 'neg-1');

        self::assertSame(NegotiationFetchStatus::Ok, $result->status);
        self::assertCount(2, $result->messages);
        self::assertSame('m1', $result->messages[0]->hhMessageId);
        self::assertSame(MessageSender::Employer, $result->messages[0]->sender);
        self::assertSame(MessageSender::Applicant, $result->messages[1]->sender);
        self::assertSame('Здравствуйте', $result->messages[0]->text);
    }

    /**
     * Устаревший вход и капча передаются своими статусами.
     *
     * @return void
     */
    public function testAuthExpiredAndCaptchaStatuses(): void
    {
        $expired = $this->createClient(new MockResponse(json_encode(['status' => 'auth_expired'], JSON_THROW_ON_ERROR)))->fetchMessages('s', 'n');
        $captcha = $this->createClient(new MockResponse(json_encode(['status' => 'captcha'], JSON_THROW_ON_ERROR)))->fetchMessages('s', 'n');

        self::assertSame(NegotiationFetchStatus::AuthExpired, $expired->status);
        self::assertSame(NegotiationFetchStatus::Captcha, $captcha->status);
    }

    /**
     * Сбой процесса — временная неудача, сообщение предохранителю об отказе.
     *
     * @return void
     */
    public function testServerErrorIsTemporaryFailure(): void
    {
        $breaker = new InMemoryCircuitBreaker();

        $result = $this->createClient(new MockResponse('', ['http_code' => 503]), $breaker)->fetchMessages('s', 'n');

        self::assertSame(NegotiationFetchStatus::TemporaryFailure, $result->status);
        self::assertSame(1, $breaker->failures['playwright-sidecar']);
    }

    /**
     * Создаёт клиента с подменённой сетью.
     *
     * @param MockResponse $response Ответ процесса
     * @param InMemoryCircuitBreaker|null $breaker Предохранитель
     * @return SidecarNegotiationsClient Клиент
     */
    private function createClient(MockResponse $response, ?InMemoryCircuitBreaker $breaker = null): SidecarNegotiationsClient
    {
        return new SidecarNegotiationsClient(new SidecarHttpClient(new MockHttpClient($response), $breaker ?? new InMemoryCircuitBreaker(), 'http://playwright:3001'));
    }
}
