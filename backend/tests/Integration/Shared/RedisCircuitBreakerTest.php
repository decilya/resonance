<?php

declare(strict_types=1);

namespace Tests\Integration\Shared;

use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use App\Shared\Infrastructure\Resilience\RedisCircuitBreaker;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Redis;
use Tests\Support\FixedClock;

/**
 * Интеграционные тесты предохранителя против настоящего Redis (TZ 8.5.8, 13):
 * после череды отказов источник закрывается на время, затем пропускается одна проба.
 */
final class RedisCircuitBreakerTest extends TestCase
{
    private Redis $redis;

    private FixedClock $clock;

    private string $service;

    /**
     * Подключается к Redis и выбирает уникальное имя источника.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $redisUrl = $_SERVER['REDIS_URL'] ?? null;
        self::assertIsString($redisUrl);
        $this->redis = (new RedisConnectionFactory())->connect($redisUrl);
        $this->clock = new FixedClock(new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
        $this->service = 'svc-' . bin2hex(random_bytes(4));
    }

    /**
     * Удаляет ключи предохранителя, созданные тестом.
     *
     * @return void
     */
    #[\Override]
    protected function tearDown(): void
    {
        $keys = $this->redis->keys('breaker:' . $this->service . ':*');
        foreach (is_array($keys) ? $keys : [] as $key) {
            $this->redis->del($key);
        }
    }

    /**
     * До порога отказов источник открыт для обращений.
     *
     * @return void
     */
    public function testAllowsUntilThresholdReached(): void
    {
        $breaker = $this->createBreaker(failureThreshold: 3);

        $breaker->recordFailure($this->service);
        $breaker->recordFailure($this->service);

        self::assertTrue($breaker->allows($this->service));
    }

    /**
     * Порог отказов достигнут — источник закрыт на заданное время.
     *
     * @return void
     */
    public function testClosesAfterThresholdFailures(): void
    {
        $breaker = $this->createBreaker(failureThreshold: 3);

        $breaker->recordFailure($this->service);
        $breaker->recordFailure($this->service);
        $breaker->recordFailure($this->service);

        self::assertFalse($breaker->allows($this->service));
    }

    /**
     * По истечении паузы пропускается ровно одна проба; пока она не завершена, остальные отклоняются.
     *
     * @return void
     */
    public function testAllowsSingleProbeAfterCooldown(): void
    {
        $breaker = $this->createBreaker(failureThreshold: 1, openSeconds: 120);
        $breaker->recordFailure($this->service);
        $this->clock->travelTo(new DateTimeImmutable('2026-12-16T10:02:01+00:00'));

        self::assertTrue($breaker->allows($this->service), 'первая проба разрешена');
        self::assertFalse($breaker->allows($this->service), 'вторая проба до результата запрещена');
    }

    /**
     * Успешная проба закрывает счётчик: источник снова доступен для всех.
     *
     * @return void
     */
    public function testSuccessfulProbeRestoresService(): void
    {
        $breaker = $this->createBreaker(failureThreshold: 1, openSeconds: 120);
        $breaker->recordFailure($this->service);
        $this->clock->travelTo(new DateTimeImmutable('2026-12-16T10:02:01+00:00'));
        $breaker->allows($this->service);

        $breaker->recordSuccess($this->service);

        self::assertTrue($breaker->allows($this->service));
        self::assertTrue($breaker->allows($this->service));
    }

    /**
     * Неудачная проба снова закрывает источник на полное время.
     *
     * @return void
     */
    public function testFailedProbeClosesAgain(): void
    {
        $breaker = $this->createBreaker(failureThreshold: 3, openSeconds: 120);
        for ($failure = 0; $failure < 3; ++$failure) {
            $breaker->recordFailure($this->service);
        }
        $this->clock->travelTo(new DateTimeImmutable('2026-12-16T10:02:01+00:00'));
        $breaker->allows($this->service);

        $breaker->recordFailure($this->service);

        self::assertFalse($breaker->allows($this->service));
    }

    /**
     * Создаёт предохранитель с заданными порогами поверх настоящего Redis.
     *
     * @param int $failureThreshold Сколько отказов закрывают источник
     * @param int $openSeconds На сколько секунд закрывается источник
     * @return RedisCircuitBreaker Предохранитель для проверки
     */
    private function createBreaker(int $failureThreshold, int $openSeconds = 120): RedisCircuitBreaker
    {
        return new RedisCircuitBreaker($this->redis, $this->clock, $failureThreshold, 60, $openSeconds);
    }
}
