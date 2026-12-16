<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\SendingPauseInterface;

/**
 * Пауза отправки для тестов: хранит флаг и причину в памяти.
 */
final class InMemorySendingPause implements SendingPauseInterface
{
    public bool $paused = false;

    public string $reason = '';

    /**
     * Ставит отправку на паузу.
     *
     * @param string $reason Причина
     * @return void
     */
    #[\Override]
    public function pause(string $reason): void
    {
        $this->paused = true;
        $this->reason = $reason;
    }

    /**
     * Снимает паузу.
     *
     * @return void
     */
    #[\Override]
    public function resume(): void
    {
        $this->paused = false;
        $this->reason = '';
    }

    /**
     * На паузе ли отправка.
     *
     * @return bool Флаг паузы
     */
    #[\Override]
    public function isPaused(): bool
    {
        return $this->paused;
    }

    /**
     * Причина паузы.
     *
     * @return string Причина
     */
    #[\Override]
    public function reason(): string
    {
        return $this->reason;
    }
}
