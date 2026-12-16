<?php

declare(strict_types=1);

namespace Tests\Integration\Shared\Redis;

use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use App\Shared\Infrastructure\Redis\RedisHeartbeatReporter;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Redis;
use Tests\Support\FixedClock;

/**
 * Интеграционный тест сердцебиения процессов против настоящего Redis.
 *
 * Проверяет контракт с наблюдением (TZ 5.6): ключ содержит момент последнего удара
 * и сам исчезает, если процесс давно умолк.
 */
final class RedisHeartbeatReporterTest extends TestCase
{
    private Redis $redis;

    private string $processName;

    /**
     * Подключается к Redis и выбирает уникальное имя процесса, чтобы тесты не мешали друг другу.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->redis = (new RedisConnectionFactory())->connect(self::redisUrl());
        $this->processName = 'test-process-' . bin2hex(random_bytes(4));
    }

    /**
     * Читает адрес Redis из окружения.
     *
     * @return string Адрес из REDIS_URL
     */
    private static function redisUrl(): string
    {
        $redisUrl = $_SERVER['REDIS_URL'] ?? null;
        self::assertIsString($redisUrl, 'REDIS_URL не задан');

        return $redisUrl;
    }

    /**
     * Убирает за собой ключ сердцебиения.
     *
     * @return void
     */
    #[\Override]
    protected function tearDown(): void
    {
        $this->redis->del(RedisHeartbeatReporter::KEY_PREFIX . $this->processName);
    }

    /**
     * Удар записывает время из часов и задаёт срок жизни ключа.
     *
     * @return void
     */
    public function testBeatStoresTimestampWithExpiry(): void
    {
        $beatMoment = new DateTimeImmutable('2026-12-16T10:00:00+00:00');
        $reporter = new RedisHeartbeatReporter($this->redis, new FixedClock($beatMoment));

        $reporter->beat($this->processName);

        $key = RedisHeartbeatReporter::KEY_PREFIX . $this->processName;
        self::assertSame((string) $beatMoment->getTimestamp(), $this->redis->get($key));
        $ttl = $this->redis->ttl($key);
        self::assertGreaterThan(0, $ttl);
        self::assertLessThanOrEqual(RedisHeartbeatReporter::TTL_SECONDS, $ttl);
    }

    /**
     * Повторный удар перезаписывает момент, а не накапливает значения.
     *
     * @return void
     */
    public function testSecondBeatOverwritesFirst(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
        $reporter = new RedisHeartbeatReporter($this->redis, $clock);
        $reporter->beat($this->processName);

        $laterMoment = new DateTimeImmutable('2026-12-16T10:00:30+00:00');
        $clock->travelTo($laterMoment);
        $reporter->beat($this->processName);

        self::assertSame(
            (string) $laterMoment->getTimestamp(),
            $this->redis->get(RedisHeartbeatReporter::KEY_PREFIX . $this->processName),
        );
    }
}
