<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Console;

use App\Shared\Infrastructure\Kafka\RequestedStopSignal;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;

/**
 * Основа долгоживущих команд (получатели, планировщик): SIGTERM и SIGINT не завершают процесс сразу, а поднимают
 * флаг остановки; цикл команды выходит сам, доработав текущее действие (TZ 5.3, п. 6). Если бы консоль Symfony
 * завершила процесс по сигналу, сообщение оборвалось бы на полуслове.
 */
abstract class StoppableCommand extends Command implements SignalableCommandInterface
{
    /**
     * @param RequestedStopSignal $stopSignal Флаг остановки, общий с циклом команды
     */
    public function __construct(private readonly RequestedStopSignal $stopSignal)
    {
        parent::__construct();
    }

    /**
     * Сигналы, которые команда обрабатывает сама.
     *
     * @return list<int> SIGTERM и SIGINT
     */
    #[\Override]
    public function getSubscribedSignals(): array
    {
        return [SIGTERM, SIGINT];
    }

    /**
     * Поднимает флаг остановки и не даёт консоли завершить процесс немедленно.
     *
     * @param int $signal Номер сигнала
     * @param int|false $previousExitCode Код выхода, предложенный прежним обработчиком
     * @return int|false false — не завершать процесс немедленно
     */
    #[\Override]
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        $this->stopSignal->requestStop();

        return false;
    }
}
