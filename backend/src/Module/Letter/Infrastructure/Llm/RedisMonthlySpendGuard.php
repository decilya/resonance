<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure\Llm;

use App\Module\Letter\Application\BudgetReservation;
use App\Module\Letter\Application\MonthlySpendGuardInterface;
use App\Shared\Domain\ClockInterface;
use InvalidArgumentException;
use Redis;
use UnexpectedValueException;

/**
 * Месячный ограничитель расходов на платные модели; счётчик в Redis по ключу «месяц».
 *
 * Проверка предела и занятие резерва — один Lua-сценарий на стороне Redis (как у окна откликов), поэтому
 * параллельные вызовы не проскакивают предел. Резерв может превысить остаток не больше чем на один вызов:
 * это осознанная погрешность, цена атомарности без блокировок.
 *
 * Расход считается в копейках как технический счётчик бюджета (Redis INCRBY работает с целыми);
 * это не цена товара, поэтому правило «деньги — строки и bcmath» второй версии здесь не применяется (ADR-006).
 * У каждого источника своя цена за тысячу токенов; расход округляется вверх.
 */
final class RedisMonthlySpendGuard implements MonthlySpendGuardInterface
{
    /** Копеек в рубле. */
    private const KOPECKS_IN_RUBLE = 100;

    /** Токенов в расчётной единице цены. */
    private const TOKENS_PER_PRICE_UNIT = 1000;

    /** Ожидаемый расход одного письма, токенов: вход (резюме, вакансия, правила) плюс ответ. Уточняется после вызова. */
    private const ESTIMATED_TOKENS_PER_CALL = 4000;

    /** Срок хранения счётчика месяца: чуть больше месяца, затем ключ исчезает сам. */
    private const KEY_TTL_SECONDS = 3_000_000;

    /**
     * Сценарий: [резерв занят (0/1)]. KEYS[1] — ключ месяца; ARGV: предел (копеек), резерв (копеек), срок жизни ключа.
     */
    private const RESERVE_SCRIPT = <<<'LUA'
local spent = tonumber(redis.call('GET', KEYS[1]) or '0')
if spent >= tonumber(ARGV[1]) then
    return 0
end
redis.call('INCRBY', KEYS[1], tonumber(ARGV[2]))
redis.call('EXPIRE', KEYS[1], tonumber(ARGV[3]))
return 1
LUA;

    /**
     * @param Redis $redis Подключение к Redis
     * @param ClockInterface $clock Часы (определяют текущий месяц)
     * @param int $monthlyLimitRubles Предел расходов за месяц, рублей (0 — платные источники запрещены)
     * @param array<string, int> $kopecksPerThousandTokens Цена тысячи токенов по источникам, копеек
     * @param string $keyPrefix Префикс ключей в Redis
     */
    public function __construct(
        private readonly Redis $redis,
        private readonly ClockInterface $clock,
        private readonly int $monthlyLimitRubles,
        private readonly array $kopecksPerThousandTokens,
        private readonly string $keyPrefix = 'llm-spend:',
    ) {
    }

    /**
     * Резервирует ожидаемую стоимость вызова, если предел месяца не достигнут.
     *
     * @param string $providerName Платный источник
     * @return BudgetReservation Резерв либо отказ
     * @throws InvalidArgumentException Если для источника не задана цена
     * @throws UnexpectedValueException Если Redis вернул неожиданный ответ
     */
    #[\Override]
    public function reserve(string $providerName): BudgetReservation
    {
        $reservedKopecks = $this->costInKopecks($providerName, self::ESTIMATED_TOKENS_PER_CALL);

        $granted = $this->redis->eval(
            self::RESERVE_SCRIPT,
            [$this->monthKey(), $this->monthlyLimitRubles * self::KOPECKS_IN_RUBLE, $reservedKopecks, self::KEY_TTL_SECONDS],
            1,
        );
        if (!is_int($granted)) {
            throw new UnexpectedValueException('Redis вернул неожиданный ответ сценария бюджета');
        }

        return $granted === 1 ? new BudgetReservation(true, $reservedKopecks) : new BudgetReservation(false, 0);
    }

    /**
     * Заменяет резерв фактическим расходом: разница (в обе стороны) добавляется к счётчику месяца.
     *
     * @param string $providerName Источник
     * @param BudgetReservation $reservation Резерв
     * @param int $tokensUsed Фактически израсходовано токенов
     * @return void
     */
    #[\Override]
    public function settle(string $providerName, BudgetReservation $reservation, int $tokensUsed): void
    {
        $difference = $this->costInKopecks($providerName, $tokensUsed) - $reservation->reservedKopecks;
        $this->redis->incrBy($this->monthKey(), $difference);
    }

    /**
     * Возвращает резерв в бюджет.
     *
     * @param BudgetReservation $reservation Резерв
     * @return void
     */
    #[\Override]
    public function release(BudgetReservation $reservation): void
    {
        $this->redis->incrBy($this->monthKey(), -$reservation->reservedKopecks);
    }

    /**
     * Стоимость расхода токенов у источника, копеек, с округлением вверх.
     *
     * @param string $providerName Источник
     * @param int $tokens Токены
     * @return int Стоимость в копейках
     * @throws InvalidArgumentException Если для источника не задана цена
     */
    private function costInKopecks(string $providerName, int $tokens): int
    {
        $price = $this->kopecksPerThousandTokens[$providerName]
            ?? throw new InvalidArgumentException(sprintf('Не задана цена за тысячу токенов для источника %s', $providerName));

        return intdiv($tokens * $price + self::TOKENS_PER_PRICE_UNIT - 1, self::TOKENS_PER_PRICE_UNIT);
    }

    /**
     * Ключ счётчика текущего месяца.
     *
     * @return string Ключ вида llm-spend:2026-12
     */
    private function monthKey(): string
    {
        return $this->keyPrefix . $this->clock->now()->format('Y-m');
    }
}
