<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resilience;

use App\Shared\Domain\CircuitBreakerInterface;
use App\Shared\Domain\ClockInterface;
use Redis;

/**
 * Предохранитель на Redis: состояние общее для всех процессов.
 *
 * Ключи на источник: счётчик отказов в окне, момент до которого источник закрыт
 * и флаг единственной пробы. После закрытия по истечении паузы пробу получает
 * один процесс (SET NX), остальные продолжают ждать результата пробы.
 */
final class RedisCircuitBreaker implements CircuitBreakerInterface
{
    /** Срок жизни метки «закрыт до»: с большим запасом, чтобы состояние пережило паузу. */
    private const OPEN_MARK_TTL_SECONDS = 3600;

    /**
     * @param Redis $redis Подключение к Redis
     * @param ClockInterface $clock Часы для отсчёта паузы
     * @param int $failureThreshold Сколько отказов в окне закрывают источник
     * @param int $failureWindowSeconds Длина окна подсчёта отказов, секунд
     * @param int $openSeconds На сколько секунд источник закрывается
     */
    public function __construct(
        private readonly Redis $redis,
        private readonly ClockInterface $clock,
        private readonly int $failureThreshold,
        private readonly int $failureWindowSeconds,
        private readonly int $openSeconds,
    ) {
    }

    /**
     * Разрешает обращение, если источник открыт или это единственная проба после паузы.
     *
     * @param string $service Имя источника
     * @return bool true, если обращаться можно
     */
    #[\Override]
    public function allows(string $service): bool
    {
        $openUntil = $this->redis->get($this->key($service, 'open_until'));
        if ($openUntil === false) {
            return true;
        }
        if (is_string($openUntil) && $this->clock->now()->getTimestamp() < (int) $openUntil) {
            return false;
        }

        // Пауза прошла: пробу получает тот, кто первым поставил флаг; флаг сам истекает, если проба потерялась.
        return (bool) $this->redis->set($this->key($service, 'probe'), '1', ['NX', 'EX' => $this->openSeconds]);
    }

    /**
     * Снимает все пометки: источник исправен.
     *
     * @param string $service Имя источника
     * @return void
     */
    #[\Override]
    public function recordSuccess(string $service): void
    {
        $this->redis->del($this->key($service, 'failures'), $this->key($service, 'open_until'), $this->key($service, 'probe'));
    }

    /**
     * Учитывает отказ; при пороге или неудачной пробе закрывает источник.
     *
     * @param string $service Имя источника
     * @return void
     */
    #[\Override]
    public function recordFailure(string $service): void
    {
        $alreadyClosed = $this->redis->exists($this->key($service, 'open_until')) > 0;
        if ($alreadyClosed) {
            // Неудачная проба: закрываем заново на полное время.
            $this->close($service);

            return;
        }

        $failureCount = $this->redis->incr($this->key($service, 'failures'));
        if ($failureCount === 1) {
            $this->redis->expire($this->key($service, 'failures'), $this->failureWindowSeconds);
        }
        if ($failureCount >= $this->failureThreshold) {
            $this->close($service);
        }
    }

    /**
     * Закрывает источник на заданное время и сбрасывает счётчик отказов и флаг пробы.
     *
     * @param string $service Имя источника
     * @return void
     */
    private function close(string $service): void
    {
        $this->redis->set(
            $this->key($service, 'open_until'),
            (string) ($this->clock->now()->getTimestamp() + $this->openSeconds),
            ['EX' => self::OPEN_MARK_TTL_SECONDS],
        );
        $this->redis->del($this->key($service, 'failures'), $this->key($service, 'probe'));
    }

    /**
     * Строит ключ Redis.
     *
     * @param string $service Имя источника
     * @param string $part Часть состояния: failures, open_until или probe
     * @return string Ключ вида breaker:сервис:часть
     */
    private function key(string $service, string $part): string
    {
        return 'breaker:' . $service . ':' . $part;
    }

    /**
     * Открыт ли предохранитель: пауза ещё не прошла. Пробу не занимает.
     *
     * @param string $service Имя источника
     * @return bool true, если обращения не пускаются
     */
    #[\Override]
    public function isOpen(string $service): bool
    {
        $openUntil = $this->redis->get($this->key($service, 'open_until'));

        return is_string($openUntil) && $this->clock->now()->getTimestamp() < (int) $openUntil;
    }
}
