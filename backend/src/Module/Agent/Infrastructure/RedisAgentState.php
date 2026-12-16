<?php

declare(strict_types=1);

namespace App\Module\Agent\Infrastructure;

use App\Module\Agent\Application\AgentStateInterface;
use App\Shared\Domain\ClockInterface;
use DateTimeImmutable;
use Redis;

/**
 * Состояние помощника в Redis: флаг «включён» и момент последнего цикла.
 * Планировщик и получатели читают его из своих процессов, поэтому состояние общее.
 */
final class RedisAgentState implements AgentStateInterface
{
    /**
     * @param Redis $redis Подключение к Redis
     * @param ClockInterface $clock Часы для метки цикла
     * @param string $keyPrefix Префикс ключей
     */
    public function __construct(
        private readonly Redis $redis,
        private readonly ClockInterface $clock,
        private readonly string $keyPrefix = 'agent:',
    ) {
    }

    /**
     * Проверяет флаг «включён».
     *
     * @return bool true, если помощник включён
     */
    #[\Override]
    public function isRunning(): bool
    {
        return $this->redis->exists($this->keyPrefix . 'enabled') > 0;
    }

    /**
     * Ставит флаг «включён».
     *
     * @return void
     */
    #[\Override]
    public function start(): void
    {
        $this->redis->set($this->keyPrefix . 'enabled', '1');
    }

    /**
     * Снимает флаг «включён».
     *
     * @return void
     */
    #[\Override]
    public function stop(): void
    {
        $this->redis->del($this->keyPrefix . 'enabled');
    }

    /**
     * Запоминает момент завершения цикла.
     *
     * @return void
     */
    #[\Override]
    public function recordCycle(): void
    {
        $this->redis->set($this->keyPrefix . 'last_cycle', (string) $this->clock->now()->getTimestamp());
    }

    /**
     * Читает момент последнего цикла.
     *
     * @return DateTimeImmutable|null Момент либо null, если циклов не было
     */
    #[\Override]
    public function lastCycleAt(): ?DateTimeImmutable
    {
        $storedTimestamp = $this->redis->get($this->keyPrefix . 'last_cycle');

        return is_string($storedTimestamp) ? new DateTimeImmutable('@' . $storedTimestamp) : null;
    }
}
