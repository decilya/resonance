<?php

declare(strict_types=1);

namespace Tests\Integration\Shared;

use App\Module\Letter\Infrastructure\Llm\RedisMonthlySpendGuard;
use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Redis;
use Tests\Support\FixedClock;

/**
 * Интеграционные тесты месячного ограничителя расходов на платные модели (TZ 12).
 */
final class RedisMonthlySpendGuardTest extends TestCase
{
    private Redis $redis;

    private string $keyPrefix;

    /**
     * Подключается к Redis и выбирает уникальный префикс ключей.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $redisUrl = $_SERVER['REDIS_URL'] ?? null;
        self::assertIsString($redisUrl);
        $this->redis = (new RedisConnectionFactory())->connect($redisUrl);
        $this->keyPrefix = 'test-spend-' . bin2hex(random_bytes(4)) . ':';
    }

    /**
     * Удаляет ключи, созданные тестом.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->redis->keys($this->keyPrefix . '*') as $key) {
            $this->redis->del($key);
        }
    }

    /**
     * Платные обращения разрешены, пока расходы не достигли месячного предела.
     *
     * @return void
     */
    public function testAllowsUntilMonthlyLimitReached(): void
    {
        $guard = $this->createGuard(limitRubles: 1, kopecksPerThousandTokens: 50, month: '2026-12-16');

        self::assertTrue($guard->allowsPaidCall());
        $guard->recordSpend('deepseek', 1000);
        self::assertTrue($guard->allowsPaidCall());
        $guard->recordSpend('deepseek', 1000);
        self::assertFalse($guard->allowsPaidCall());
    }

    /**
     * Новый месяц начинает счёт заново.
     *
     * @return void
     */
    public function testNewMonthResetsSpend(): void
    {
        $decemberGuard = $this->createGuard(1, 100, '2026-12-16');
        $decemberGuard->recordSpend('deepseek', 1000);
        self::assertFalse($decemberGuard->allowsPaidCall());

        $januaryGuard = $this->createGuard(1, 100, '2027-01-02');

        self::assertTrue($januaryGuard->allowsPaidCall());
    }

    /**
     * Нулевой предел запрещает платные обращения совсем (так задано в тестовом окружении).
     *
     * @return void
     */
    public function testZeroLimitForbidsPaidCalls(): void
    {
        self::assertFalse($this->createGuard(0, 50, '2026-12-16')->allowsPaidCall());
    }

    /**
     * Создаёт ограничитель на заданный месяц.
     *
     * @param int $limitRubles Месячный предел, рублей
     * @param int $kopecksPerThousandTokens Цена тысячи токенов, копеек
     * @param string $month Дата внутри нужного месяца
     * @return RedisMonthlySpendGuard Ограничитель для проверки
     */
    private function createGuard(int $limitRubles, int $kopecksPerThousandTokens, string $month): RedisMonthlySpendGuard
    {
        return new RedisMonthlySpendGuard(
            $this->redis,
            new FixedClock(new DateTimeImmutable($month . 'T10:00:00+00:00')),
            $limitRubles,
            $kopecksPerThousandTokens,
            $this->keyPrefix,
        );
    }
}
