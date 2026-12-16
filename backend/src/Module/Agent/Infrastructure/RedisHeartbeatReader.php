<?php

declare(strict_types=1);

namespace App\Module\Agent\Infrastructure;

use App\Module\Agent\Application\HeartbeatReaderInterface;
use App\Module\Agent\Application\ProcessHeartbeat;
use App\Shared\Infrastructure\Redis\RedisHeartbeatReporter;
use DateTimeImmutable;
use Redis;

/**
 * Читает сердцебиения процессов из ключей heartbeat:{процесс}, которые пишет RedisHeartbeatReporter.
 */
final class RedisHeartbeatReader implements HeartbeatReaderInterface
{
    /**
     * @param Redis $redis Подключение к Redis
     */
    public function __construct(private readonly Redis $redis)
    {
    }

    /**
     * Находит все ключи сердцебиений и читает момент последнего удара.
     *
     * @return list<ProcessHeartbeat> Сердцебиения процессов
     */
    #[\Override]
    public function readAll(): array
    {
        $heartbeats = [];
        $prefixLength = strlen(RedisHeartbeatReporter::KEY_PREFIX);

        $keys = $this->redis->keys(RedisHeartbeatReporter::KEY_PREFIX . '*');
        foreach (is_array($keys) ? $keys : [] as $key) {
            $storedTimestamp = $this->redis->get($key);
            // Ключ мог истечь между перечислением и чтением — такого процесса уже нет.
            if (is_string($storedTimestamp)) {
                $heartbeats[] = new ProcessHeartbeat(substr($key, $prefixLength), new DateTimeImmutable('@' . $storedTimestamp));
            }
        }

        return $heartbeats;
    }
}
