<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure\Llm;

use App\Module\Letter\Application\MonthlySpendGuardInterface;
use App\Shared\Domain\ClockInterface;
use Redis;

/**
 * Месячный ограничитель расходов на платные модели; счётчик в Redis по ключу «месяц».
 *
 * Расход считается в копейках как технический счётчик бюджета (Redis INCRBY работает с целыми);
 * это не цена товара, поэтому правило «деньги — строки и bcmath» второй версии здесь не применяется.
 * Расход округляется вверх, чтобы бюджет не превышался из-за округления вниз.
 */
final class RedisMonthlySpendGuard implements MonthlySpendGuardInterface
{
    /** Копеек в рубле. */
    private const KOPECKS_IN_RUBLE = 100;

    /** Токенов в расчётной единице цены. */
    private const TOKENS_PER_PRICE_UNIT = 1000;

    /** Срок хранения счётчика месяца: чуть больше месяца, затем ключ исчезает сам. */
    private const KEY_TTL_SECONDS = 3_000_000;

    /**
     * @param Redis $redis Подключение к Redis
     * @param ClockInterface $clock Часы (определяют текущий месяц)
     * @param int $monthlyLimitRubles Предел расходов за месяц, рублей (0 — платные источники запрещены)
     * @param int $kopecksPerThousandTokens Цена тысячи токенов платных источников, копеек
     * @param string $keyPrefix Префикс ключей в Redis
     */
    public function __construct(
        private readonly Redis $redis,
        private readonly ClockInterface $clock,
        private readonly int $monthlyLimitRubles,
        private readonly int $kopecksPerThousandTokens,
        private readonly string $keyPrefix = 'llm-spend:',
    ) {
    }

    /**
     * Проверяет, что расходы месяца ниже предела.
     *
     * @return bool true, если платные обращения разрешены
     */
    public function allowsPaidCall(): bool
    {
        $storedSpend = $this->redis->get($this->monthKey());
        // Ключа нет (false) — в этом месяце ещё ничего не потрачено.
        $spentKopecks = is_string($storedSpend) ? (int) $storedSpend : 0;

        return $spentKopecks < $this->monthlyLimitRubles * self::KOPECKS_IN_RUBLE;
    }

    /**
     * Добавляет расход к счётчику месяца.
     *
     * @param string $providerName Источник (в счётчик не входит, нужен интерфейсу для будущей раздельной статистики)
     * @param int $tokensUsed Израсходовано токенов
     * @return void
     */
    public function recordSpend(string $providerName, int $tokensUsed): void
    {
        $costKopecks = intdiv($tokensUsed * $this->kopecksPerThousandTokens + self::TOKENS_PER_PRICE_UNIT - 1, self::TOKENS_PER_PRICE_UNIT);
        $this->redis->incrBy($this->monthKey(), $costKopecks);
        $this->redis->expire($this->monthKey(), self::KEY_TTL_SECONDS);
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
