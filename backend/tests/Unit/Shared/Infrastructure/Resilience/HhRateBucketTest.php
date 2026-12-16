<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Infrastructure\Resilience;

use App\Shared\Infrastructure\Resilience\HhRateBucket;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Тесты токен-бакета обращений к hh.ru (30 запросов в минуту на поиск).
 */
final class HhRateBucketTest extends TestCase
{
    /**
     * Первые 30 обращений проходят, 31-е отклоняется с подсказкой, сколько ждать.
     *
     * @return void
     */
    public function testThirtyRequestsPassThirtyFirstDenied(): void
    {
        $bucket = $this->createBucketWithMinuteLimit(30);

        for ($requestNumber = 1; $requestNumber <= 30; ++$requestNumber) {
            self::assertTrue($bucket->tryAcquire('search')->granted, "запрос $requestNumber должен пройти");
        }

        $denied = $bucket->tryAcquire('search');
        self::assertFalse($denied->granted);
        self::assertGreaterThan(0, $denied->retryAfterSeconds);
        // Бакет пополняется раз в минуту; секунда запаса — на округление.
        self::assertLessThanOrEqual(61, $denied->retryAfterSeconds);
    }

    /**
     * Разные области (поиск и, например, описания) считаются независимо.
     *
     * @return void
     */
    public function testScopesAreIndependent(): void
    {
        $bucket = $this->createBucketWithMinuteLimit(1);

        self::assertTrue($bucket->tryAcquire('search')->granted);
        self::assertFalse($bucket->tryAcquire('search')->granted);
        self::assertTrue($bucket->tryAcquire('details')->granted);
    }

    /**
     * Собирает бакет в памяти с заданным пределом в минуту.
     *
     * @param int $requestsPerMinute Размер бакета и скорость пополнения в минуту
     * @return HhRateBucket Бакет для проверки
     */
    private function createBucketWithMinuteLimit(int $requestsPerMinute): HhRateBucket
    {
        return new HhRateBucket(new RateLimiterFactory(
            [
                'id' => 'hh_test',
                'policy' => 'token_bucket',
                'limit' => $requestsPerMinute,
                'rate' => ['interval' => '1 minute', 'amount' => $requestsPerMinute],
            ],
            new InMemoryStorage(),
        ));
    }
}
