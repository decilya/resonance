<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Redis;

use App\Shared\Domain\SendingPauseInterface;
use Redis;

/**
 * Пауза отправки в Redis: общий флаг для всех процессов-получателей.
 */
final class RedisSendingPause implements SendingPauseInterface
{
    /** Ключ с причиной паузы; существование ключа и есть пауза. */
    public const string KEY = 'agent:sending_paused';

    /**
     * @param Redis $redis Подключение к Redis
     */
    public function __construct(private readonly Redis $redis)
    {
    }

    /**
     * Ставит паузу и запоминает причину.
     *
     * @param string $reason Причина паузы
     * @return void
     */
    #[\Override]
    public function pause(string $reason): void
    {
        $this->redis->set(self::KEY, $reason);
    }

    /**
     * Снимает паузу.
     *
     * @return void
     */
    #[\Override]
    public function resume(): void
    {
        $this->redis->del(self::KEY);
    }

    /**
     * Проверяет наличие флага паузы.
     *
     * @return bool true, если пауза стоит
     */
    #[\Override]
    public function isPaused(): bool
    {
        return $this->redis->exists(self::KEY) > 0;
    }

    /**
     * Читает причину паузы.
     *
     * @return string Причина; пустая строка, если паузы нет
     */
    #[\Override]
    public function reason(): string
    {
        $storedReason = $this->redis->get(self::KEY);

        return is_string($storedReason) ? $storedReason : '';
    }
}
