<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy\Infrastructure;

use App\Module\Vacancy\Application\HhAccessDeniedException;
use App\Module\Vacancy\Application\HhApiUnavailableException;
use App\Module\Vacancy\Application\HhRateLimitedException;
use App\Module\Vacancy\Infrastructure\HhJsonReader;
use App\Module\Vacancy\Infrastructure\HhPublicApiClient;
use App\Module\Vacancy\Infrastructure\HhVacancyMapper;
use App\Shared\Infrastructure\Resilience\HhRateBucket;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Тесты клиента открытого API hh.ru: разбор ответов в доменные объекты
 * и превращение отказов hh.ru в понятные исключения.
 */
final class HhPublicApiClientTest extends TestCase
{
    private const string API_BASE_URL = 'https://api.hh.ru';

    /**
     * Страница выдачи даёт номера вакансий и число страниц.
     *
     * @return void
     */
    public function testSearchPageReturnsIdsAndPageCount(): void
    {
        $client = $this->clientAnswering(new MockResponse(
            json_encode(['items' => [['id' => '111'], ['id' => '222']], 'pages' => 3], JSON_THROW_ON_ERROR),
        ));

        $page = $client->searchPage('php symfony', 0);

        self::assertSame(['111', '222'], $page->hhVacancyIds);
        self::assertSame(3, $page->totalPages);
    }

    /**
     * Описание вакансии разбирается: зарплата, город, формат, занятость, дата, HTML превращается в текст.
     *
     * @return void
     */
    public function testFetchDetailsMapsAllFields(): void
    {
        $client = $this->clientAnswering(new MockResponse($this->encodeJson([
            'id' => '555',
            'name' => 'PHP-разработчик',
            'description' => '<p>Ищем <strong>разработчика</strong></p><ul><li>Symfony</li><li>Kafka</li></ul>',
            'employer' => ['id' => '77', 'name' => 'ООО Ромашка'],
            'salary' => ['from' => 200000, 'to' => 300000, 'currency' => 'RUR'],
            'area' => ['name' => 'Москва'],
            'work_format' => [['id' => 'REMOTE']],
            'employment' => ['id' => 'full'],
            'alternate_url' => 'https://hh.ru/vacancy/555',
            'published_at' => '2026-12-16T12:00:00+0300',
        ])));

        $vacancy = $client->fetchDetails('555');

        self::assertSame('555', $vacancy->hhVacancyId);
        self::assertSame('PHP-разработчик', $vacancy->title);
        self::assertSame('ООО Ромашка', $vacancy->companyName);
        self::assertSame('77', $vacancy->companyHhId);
        self::assertSame(200000, $vacancy->salary->from);
        self::assertSame(300000, $vacancy->salary->to);
        self::assertSame('RUB', $vacancy->salary->currency);
        self::assertSame('Москва', $vacancy->city);
        self::assertSame('remote', $vacancy->workFormat);
        self::assertSame('full', $vacancy->employment);
        self::assertSame('2026-12-16T09:00:00+00:00', $vacancy->publishedAt->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
        self::assertStringContainsString('Ищем разработчика', $vacancy->description);
        self::assertStringContainsString("Symfony\n", $vacancy->description);
        self::assertStringNotContainsString('<', $vacancy->description);
        self::assertNull($vacancy->codeWord);
    }

    /**
     * Зарплата не указана — остаётся неуказанной (null), а не нулём.
     *
     * @return void
     */
    public function testMissingSalaryStaysUnspecified(): void
    {
        $client = $this->clientAnswering(new MockResponse($this->encodeJson([
            'id' => '556',
            'name' => 'Backend',
            'description' => 'Текст',
            'employer' => null,
            'salary' => null,
            'area' => null,
            'schedule' => ['id' => 'fullDay'],
            'employment' => ['id' => 'part'],
            'alternate_url' => 'https://hh.ru/vacancy/556',
            'published_at' => '2026-12-16T12:00:00+0300',
        ])));

        $vacancy = $client->fetchDetails('556');

        self::assertTrue($vacancy->salary->isUnspecified());
        self::assertNull($vacancy->companyName);
        self::assertNull($vacancy->city);
        self::assertSame('office', $vacancy->workFormat);
        self::assertSame('part', $vacancy->employment);
    }

    /**
     * 403 — открытый API отказал в доступе: вызывающий переключится на запасной путь.
     *
     * @return void
     */
    public function testForbiddenBecomesAccessDenied(): void
    {
        $client = $this->clientAnswering(new MockResponse('', ['http_code' => 403]));

        $this->expectException(HhAccessDeniedException::class);

        $client->searchPage('php', 0);
    }

    /**
     * 429 — слишком много запросов: исключение несёт паузу из заголовка Retry-After.
     *
     * @return void
     */
    public function testTooManyRequestsCarriesRetryAfter(): void
    {
        $client = $this->clientAnswering(new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 42']]));

        try {
            $client->searchPage('php', 0);
            self::fail('Ожидалось HhRateLimitedException');
        } catch (HhRateLimitedException $limited) {
            self::assertSame(42, $limited->retryAfterSeconds);
        }
    }

    /**
     * 5xx на стороне hh.ru — временная недоступность.
     *
     * @return void
     */
    public function testServerErrorBecomesUnavailable(): void
    {
        $client = $this->clientAnswering(new MockResponse('', ['http_code' => 503]));

        $this->expectException(HhApiUnavailableException::class);

        $client->fetchDetails('1');
    }

    /**
     * Ответ hh.ru не JSON (например, страница шлюза): это недоступность hh.ru, а не необработанное исключение разбора.
     *
     * @return void
     */
    public function testUnreadableBodyBecomesUnavailable(): void
    {
        $client = $this->clientAnswering(new MockResponse('<html>bad gateway</html>'));

        $this->expectException(HhApiUnavailableException::class);

        $client->searchPage('php', 0);
    }

    /**
     * Токен-бакет исчерпан: к hh.ru не ходим, сообщаем сколько ждать.
     *
     * @return void
     */
    public function testExhaustedBucketStopsRequestsBeforeNetwork(): void
    {
        $requestCount = 0;
        $httpClient = new MockHttpClient(function () use (&$requestCount): MockResponse {
            ++$requestCount;

            return new MockResponse(json_encode(['items' => [], 'pages' => 1], JSON_THROW_ON_ERROR));
        }, self::API_BASE_URL);
        $client = new HhPublicApiClient($httpClient, $this->bucketAllowing(1), self::API_BASE_URL, $reader = new HhJsonReader(), new HhVacancyMapper($reader));
        $client->searchPage('php', 0);

        try {
            $client->searchPage('php', 1);
            self::fail('Ожидалось HhRateLimitedException');
        } catch (HhRateLimitedException $limited) {
            self::assertGreaterThan(0, $limited->retryAfterSeconds);
        }
        self::assertSame(1, $requestCount);
    }

    /**
     * Строит клиента, которому HTTP-клиент отвечает заданным ответом.
     *
     * @param MockResponse $response Ответ hh.ru
     * @return HhPublicApiClient Клиент для проверки
     */
    private function clientAnswering(MockResponse $response): HhPublicApiClient
    {
        return new HhPublicApiClient(new MockHttpClient($response, self::API_BASE_URL), $this->bucketAllowing(30), self::API_BASE_URL, $reader = new HhJsonReader(), new HhVacancyMapper($reader));
    }

    /**
     * Строит токен-бакет с заданным числом разрешённых запросов в минуту.
     *
     * @param int $requestsPerMinute Размер бакета
     * @return HhRateBucket Бакет в памяти
     */
    private function bucketAllowing(int $requestsPerMinute): HhRateBucket
    {
        return new HhRateBucket(new RateLimiterFactory(
            ['id' => 'hh', 'policy' => 'token_bucket', 'limit' => $requestsPerMinute, 'rate' => ['interval' => '1 minute', 'amount' => $requestsPerMinute]],
            new InMemoryStorage(),
        ));
    }

    /**
     * Кодирует ответ hh.ru в JSON.
     *
     * @param array<string, mixed> $vacancyJson Данные ответа
     * @return string JSON-строка
     */
    private function encodeJson(array $vacancyJson): string
    {
        return json_encode($vacancyJson, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
