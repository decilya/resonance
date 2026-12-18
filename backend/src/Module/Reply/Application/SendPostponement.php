<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Решение шлюза проверок: отправку нужно отложить (и на сколько) либо можно продолжать.
 */
final readonly class SendPostponement
{
    /**
     * @param bool $isRequired true, если отправку нужно отложить
     * @param int $delaySeconds Через сколько секунд вернуться к отклику; 0, если откладывать не нужно
     * @param string $reason Причина отсрочки для журнала; пусто, если откладывать не нужно
     */
    private function __construct(
        public bool $isRequired,
        public int $delaySeconds,
        public string $reason,
    ) {
    }

    /**
     * Откладывать не нужно: проверки пройдены.
     *
     * @return self Решение «продолжать»
     */
    public static function notNeeded(): self
    {
        return new self(false, 0, '');
    }

    /**
     * Отложить отправку.
     *
     * @param int $delaySeconds Через сколько секунд вернуться к отклику
     * @param string $reason Причина отсрочки
     * @return self Решение «отложить»
     */
    public static function until(int $delaySeconds, string $reason): self
    {
        return new self(true, $delaySeconds, $reason);
    }
}
