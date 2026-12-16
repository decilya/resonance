<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Reply\Application\ReplyWindowReservation;
use App\Module\Reply\Application\SlidingReplyWindowInterface;
use DateTimeImmutable;
use Redis;

/**
 * Скользящее окно 24 часа в Redis: упорядоченное множество отметок времени на владельца.
 *
 * Очистка устаревших отметок, проверка предела и запись новой отметки выполняются одним
 * Lua-сценарием на стороне Redis, поэтому два процесса не могут проскочить предел одновременно
 * (TZ 8.7.3).
 */
final class RedisSlidingReplyWindow implements SlidingReplyWindowInterface
{
    /** Префикс ключей окна. */
    public const KEY_PREFIX = 'reply-window:';

    /** Длина окна, миллисекунд (24 часа). */
    private const WINDOW_MILLISECONDS = 86_400_000;

    /**
     * Сценарий: [разрешено (0/1), занято, миллисекунд до освобождения].
     * KEYS[1] — ключ окна; ARGV: текущий момент (мс), длина окна (мс), предел, номер резервации.
     */
    private const RESERVE_SCRIPT = <<<'LUA'
local key = KEYS[1]
local now = tonumber(ARGV[1])
local window = tonumber(ARGV[2])
local limit = tonumber(ARGV[3])
redis.call('ZREMRANGEBYSCORE', key, '-inf', now - window)
local used = redis.call('ZCARD', key)
if used >= limit then
    local oldest = redis.call('ZRANGE', key, 0, 0, 'WITHSCORES')
    return {0, used, tonumber(oldest[2]) + window - now}
end
redis.call('ZADD', key, now, ARGV[4])
redis.call('PEXPIRE', key, window)
return {1, used + 1, 0}
LUA;

    /**
     * @param Redis $redis Подключение к Redis
     * @param int $dailyLimit Жёсткий предел откликов за окно (200)
     */
    public function __construct(
        private readonly Redis $redis,
        private readonly int $dailyLimit,
    ) {
    }

    /**
     * Атомарно проверяет предел и занимает место.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $now Текущий момент
     * @return ReplyWindowReservation Место занято либо отказ с временем ожидания
     */
    #[\Override]
    public function reserve(string $userId, DateTimeImmutable $now): ReplyWindowReservation
    {
        $reservationId = bin2hex(random_bytes(8));

        $scriptResult = $this->redis->eval(
            self::RESERVE_SCRIPT,
            [self::KEY_PREFIX . $userId, (int) $now->format('Uv'), self::WINDOW_MILLISECONDS, $this->dailyLimit, $reservationId],
            1,
        );
        if (!is_array($scriptResult) || count($scriptResult) !== 3 || !is_int($scriptResult[0]) || !is_int($scriptResult[1]) || !is_int($scriptResult[2])) {
            throw new \UnexpectedValueException('Redis вернул неожиданный ответ сценария окна откликов');
        }
        [$granted, $usedCount, $millisecondsUntilFree] = $scriptResult;

        return new ReplyWindowReservation(
            $granted === 1,
            $granted === 1 ? $reservationId : '',
            $usedCount,
            (int) ceil($millisecondsUntilFree / 1000),
        );
    }

    /**
     * Удаляет отметку резервации.
     *
     * @param string $userId UUID владельца
     * @param string $reservationId Номер резервации
     * @return void
     */
    #[\Override]
    public function release(string $userId, string $reservationId): void
    {
        $this->redis->zRem(self::KEY_PREFIX . $userId, $reservationId);
    }
}
