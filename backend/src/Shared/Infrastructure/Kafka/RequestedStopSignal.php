<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Kafka;

use App\Shared\Application\Messaging\StopSignalInterface;

/**
 * Флаг «просили остановиться». Поднимает его команда, получив SIGTERM или SIGINT от консоли Symfony, а выход делает
 * сам цикл после того, как доработает и подтвердит текущее сообщение (TZ 5.3, п. 6). Свои обработчики сигналов
 * здесь не ставятся: консоль Symfony перехватывает их раньше и завершила бы процесс на полуслове.
 */
final class RequestedStopSignal implements StopSignalInterface
{
    private bool $stopRequested = false;

    /**
     * Поднимает флаг остановки.
     *
     * @return void
     */
    public function requestStop(): void
    {
        $this->stopRequested = true;
    }

    /**
     * Просили ли остановиться.
     *
     * @return bool true после requestStop()
     */
    #[\Override]
    public function shouldStop(): bool
    {
        return $this->stopRequested;
    }
}
