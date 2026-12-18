<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Redis;

use App\Shared\Domain\ClockInterface;
use App\Shared\Domain\HeartbeatReporterInterface;
use Redis;

/**
 * Хранит сердцебиения процессов в Redis: ключ heartbeat:{процесс} со временем последнего удара.
 *
 * Ключ живёт TTL_SECONDS: если процесс умолк надолго, запись исчезает сама,
 * а промежуточное состояние «давно не бился, но запись ещё есть» читатель
 * определяет по сохранённому времени (порог протухания — 90 секунд).
 */
final readonly class RedisHeartbeatReporter implements HeartbeatReporterInterface
{
    /** Префикс ключей сердцебиения в Redis. */
    public const string KEY_PREFIX = 'heartbeat:';

    /** Срок жизни ключа, секунд: заметно больше порога протухания, чтобы «протухший» отличался от «исчез». */
    public const int TTL_SECONDS = 600;

    /**
     * @param Redis $redis Подключение к Redis
     * @param ClockInterface $clock Часы, по которым записывается момент удара
     */
    public function __construct(
        private Redis $redis,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Записывает момент удара и продлевает срок жизни ключа.
     *
     * @param string $processName Имя процесса
     * @return void
     */
    #[\Override]
    public function beat(string $processName): void
    {
        $this->redis->set(
            self::KEY_PREFIX . $processName,
            (string) $this->clock->now()->getTimestamp(),
            ['EX' => self::TTL_SECONDS],
        );
    }
}
