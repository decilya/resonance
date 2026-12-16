<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Reply;

use App\Module\Reply\Infrastructure\RedisSlidingReplyWindow;
use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Redis;

/**
 * Интеграционные тесты скользящего окна откликов за 24 часа против настоящего Redis (TZ 8.7.3).
 */
final class RedisSlidingReplyWindowTest extends TestCase
{
    private Redis $redis;

    private string $userId;

    /**
     * Подключается к Redis и выбирает уникального «владельца».
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $redisUrl = $_SERVER['REDIS_URL'] ?? null;
        self::assertIsString($redisUrl);
        $this->redis = (new RedisConnectionFactory())->connect($redisUrl);
        $this->userId = 'user-' . bin2hex(random_bytes(4));
    }

    /**
     * Удаляет множество владельца.
     *
     * @return void
     */
    #[\Override]
    protected function tearDown(): void
    {
        $this->redis->del(RedisSlidingReplyWindow::KEY_PREFIX . $this->userId);
    }

    /**
     * Пока предел не достигнут, места выдаются и счёт растёт; на пределе — отказ со временем ожидания.
     *
     * @return void
     */
    public function testReservesUntilLimitThenDenies(): void
    {
        $window = new RedisSlidingReplyWindow($this->redis, 3);
        $now = new DateTimeImmutable('2026-12-16T10:00:00+00:00');

        $first = $window->reserve($this->userId, $now);
        $window->reserve($this->userId, $now->modify('+1 minute'));
        $third = $window->reserve($this->userId, $now->modify('+2 minutes'));
        $fourth = $window->reserve($this->userId, $now->modify('+3 minutes'));

        self::assertTrue($first->granted);
        self::assertSame(1, $first->usedCount);
        self::assertTrue($third->granted);
        self::assertSame(3, $third->usedCount);
        self::assertFalse($fourth->granted);
        // Самая старая отметка в 10:00 освободит место ровно через сутки после неё: 24ч минус 3 минуты.
        self::assertSame(24 * 3600 - 180, $fourth->secondsUntilFree);
    }

    /**
     * Окно скользящее: через 24 часа после самой старой отметки место освобождается.
     *
     * @return void
     */
    public function testOldReservationsLeaveTheWindow(): void
    {
        $window = new RedisSlidingReplyWindow($this->redis, 1);
        $now = new DateTimeImmutable('2026-12-16T10:00:00+00:00');
        $window->reserve($this->userId, $now);

        self::assertFalse($window->reserve($this->userId, $now->modify('+23 hours'))->granted);
        self::assertTrue($window->reserve($this->userId, $now->modify('+24 hours +1 second'))->granted);
    }

    /**
     * Освобождённая резервация возвращает место (отправка не удалась).
     *
     * @return void
     */
    public function testReleaseGivesSlotBack(): void
    {
        $window = new RedisSlidingReplyWindow($this->redis, 1);
        $now = new DateTimeImmutable('2026-12-16T10:00:00+00:00');
        $reservation = $window->reserve($this->userId, $now);

        $window->release($this->userId, $reservation->reservationId);

        self::assertTrue($window->reserve($this->userId, $now)->granted);
    }

    /**
     * Два «процесса» (две копии окна) делят один предел: проскочить его одновременно нельзя.
     *
     * @return void
     */
    public function testTwoInstancesShareLimit(): void
    {
        $firstProcess = new RedisSlidingReplyWindow($this->redis, 2);
        $secondProcess = new RedisSlidingReplyWindow($this->redis, 2);
        $now = new DateTimeImmutable('2026-12-16T10:00:00+00:00');

        $results = [
            $firstProcess->reserve($this->userId, $now)->granted,
            $secondProcess->reserve($this->userId, $now)->granted,
            $firstProcess->reserve($this->userId, $now)->granted,
            $secondProcess->reserve($this->userId, $now)->granted,
        ];

        self::assertSame([true, true, false, false], $results);
    }
}
