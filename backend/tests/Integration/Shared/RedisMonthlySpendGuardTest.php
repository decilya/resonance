<?php

declare(strict_types=1);

namespace Tests\Integration\Shared;

use App\Module\Letter\Infrastructure\Llm\RedisMonthlySpendGuard;
use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Redis;
use Tests\Support\FixedClock;

/**
 * Интеграционные тесты месячного ограничителя расходов на платные модели (TZ 12) против настоящего Redis.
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
    #[\Override]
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
    #[\Override]
    protected function tearDown(): void
    {
        $keys = $this->redis->keys($this->keyPrefix . '*');
        foreach (is_array($keys) ? $keys : [] as $key) {
            $this->redis->del($key);
        }
    }

    /**
     * Резервы выдаются, пока месячный предел не достигнут; после — отказ.
     * Цена 100 копеек за тысячу токенов, ожидаемый вызов 4000 токенов = 400 копеек; предел 5 рублей.
     *
     * @return void
     */
    public function testReservesUntilLimitThenDenies(): void
    {
        $guard = $this->createGuard(limitRubles: 5, prices: ['deepseek' => 100], date: '2026-12-16');

        $first = $guard->reserve('deepseek');
        $second = $guard->reserve('deepseek');

        self::assertTrue($first->granted);
        self::assertSame(400, $first->reservedKopecks);
        // Предел 500 копеек: после первого резерва потрачено 400 < 500, второй резерв ещё допустим (погрешность не больше одного вызова).
        self::assertTrue($second->granted);
        self::assertFalse($guard->reserve('deepseek')->granted);
    }

    /**
     * Два «процесса» делят один счётчик: при пределе на один резерв только один из них его получает.
     *
     * @return void
     */
    public function testTwoGuardsCannotBothPassNearTheLimit(): void
    {
        $firstProcess = $this->createGuard(limitRubles: 4, prices: ['deepseek' => 100], date: '2026-12-16');
        $secondProcess = $this->createGuard(limitRubles: 4, prices: ['deepseek' => 100], date: '2026-12-16');

        $results = [
            $firstProcess->reserve('deepseek')->granted,
            $secondProcess->reserve('deepseek')->granted,
            $firstProcess->reserve('deepseek')->granted,
        ];

        // Предел 400 копеек = ровно один резерв по 400.
        self::assertSame([true, false, false], $results);
    }

    /**
     * Уточнение заменяет резерв фактическим расходом: дешёвый вызов освобождает бюджет, дорогой — съедает.
     *
     * @return void
     */
    public function testSettleReplacesReservationWithActualCost(): void
    {
        $guard = $this->createGuard(limitRubles: 4, prices: ['deepseek' => 100], date: '2026-12-16');
        $reservation = $guard->reserve('deepseek');

        // Фактически 1000 токенов = 100 копеек вместо 400 зарезервированных: в бюджете снова есть место.
        $guard->settle('deepseek', $reservation, 1000);

        self::assertTrue($guard->reserve('deepseek')->granted);
    }

    /**
     * Возвращённый резерв (вызов не состоялся) освобождает бюджет полностью.
     *
     * @return void
     */
    public function testReleaseReturnsBudget(): void
    {
        $guard = $this->createGuard(limitRubles: 4, prices: ['deepseek' => 100], date: '2026-12-16');
        $reservation = $guard->reserve('deepseek');
        self::assertFalse($guard->reserve('deepseek')->granted);

        $guard->release($reservation);

        self::assertTrue($guard->reserve('deepseek')->granted);
    }

    /**
     * Новый месяц начинает счёт заново.
     *
     * @return void
     */
    public function testNewMonthResetsSpend(): void
    {
        $decemberGuard = $this->createGuard(limitRubles: 4, prices: ['deepseek' => 100], date: '2026-12-16');
        $decemberGuard->reserve('deepseek');
        self::assertFalse($decemberGuard->reserve('deepseek')->granted);

        $januaryGuard = $this->createGuard(limitRubles: 4, prices: ['deepseek' => 100], date: '2027-01-02');

        self::assertTrue($januaryGuard->reserve('deepseek')->granted);
    }

    /**
     * Нулевой предел запрещает платные обращения совсем (так задано в тестовом окружении).
     *
     * @return void
     */
    public function testZeroLimitForbidsPaidCalls(): void
    {
        self::assertFalse($this->createGuard(0, ['deepseek' => 20], '2026-12-16')->reserve('deepseek')->granted);
    }

    /**
     * У каждого источника своя цена; для неизвестного источника резерв невозможен.
     *
     * @return void
     */
    public function testPriceIsPerProviderAndUnknownProviderIsRejected(): void
    {
        $guard = $this->createGuard(limitRubles: 100, prices: ['cheap' => 10, 'dear' => 50], date: '2026-12-16');

        self::assertSame(40, $guard->reserve('cheap')->reservedKopecks);
        self::assertSame(200, $guard->reserve('dear')->reservedKopecks);

        $this->expectException(InvalidArgumentException::class);
        $guard->reserve('unknown');
    }

    /**
     * Создаёт ограничитель на заданную дату.
     *
     * @param int $limitRubles Месячный предел, рублей
     * @param array<string, int> $prices Цена тысячи токенов по источникам, копеек
     * @param string $date Дата внутри нужного месяца
     * @return RedisMonthlySpendGuard Ограничитель для проверки
     */
    private function createGuard(int $limitRubles, array $prices, string $date): RedisMonthlySpendGuard
    {
        return new RedisMonthlySpendGuard(
            $this->redis,
            new FixedClock(new DateTimeImmutable($date . 'T10:00:00+00:00')),
            $limitRubles,
            $prices,
            $this->keyPrefix,
        );
    }
}
