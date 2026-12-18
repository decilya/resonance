<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Redis;

use InvalidArgumentException;
use Redis;

/**
 * Создаёт подключение к Redis из адреса вида redis://host:port.
 *
 * Вынесено в фабрику, чтобы адрес жил в переменной окружения REDIS_URL,
 * а потребители получали готовый клиент через конструктор.
 */
final class RedisConnectionFactory
{
    /** Порт Redis по умолчанию, если в адресе он не указан. */
    private const int DEFAULT_PORT = 6379;

    /**
     * Подключается к Redis по адресу.
     *
     * @param string $redisUrl Адрес вида redis://host[:port]
     * @return Redis Подключённый клиент
     * @throws InvalidArgumentException Если адрес не разбирается или без хоста
     */
    public function connect(string $redisUrl): Redis
    {
        $urlParts = parse_url($redisUrl);
        if ($urlParts === false || !isset($urlParts['host'])) {
            throw new InvalidArgumentException('REDIS_URL должен иметь вид redis://host[:port]');
        }

        $redis = new Redis();
        $redis->connect($urlParts['host'], $urlParts['port'] ?? self::DEFAULT_PORT);

        return $redis;
    }
}
