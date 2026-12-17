<?php

declare(strict_types=1);

namespace App\Module\Agent\UI\Console;

use App\Module\Agent\Application\SchedulerLoop;
use App\Shared\Infrastructure\Kafka\RequestedStopSignal;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Долгоживущий планировщик: app:scheduler:run. Раз в 5 минут ставит задания на поиск и опрашивает переписку
 * (пока помощник включён), раз в сутки в 04:00 по Москве чистит устаревшие данные. Останавливается по SIGTERM
 * между проходами, как app:consume.
 */
#[AsCommand(name: 'app:scheduler:run', description: 'Запускает планировщик периодических задач')]
final class SchedulerCommand extends Command implements SignalableCommandInterface
{
    /**
     * @param SchedulerLoop $loop Цикл планировщика
     * @param LoggerInterface $logger Журнал
     * @param RequestedStopSignal $stopSignal Флаг остановки, общий с циклом
     */
    public function __construct(
        private readonly SchedulerLoop $loop,
        private readonly LoggerInterface $logger,
        private readonly RequestedStopSignal $stopSignal,
    ) {
        parent::__construct();
    }

    /**
     * Запускает цикл и пишет в журнал начало и конец работы.
     *
     * @param InputInterface $input Ввод команды (не используется)
     * @param OutputInterface $output Вывод в консоль (не используется)
     * @return int Код завершения
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->logger->info('Планировщик запущен');
        $this->loop->run();
        $this->logger->info('Планировщик остановлен по сигналу');

        return Command::SUCCESS;
    }

    /**
     * Сигналы, которые команда обрабатывает сама: остановка между проходами.
     *
     * @return list<int> SIGTERM и SIGINT
     */
    #[\Override]
    public function getSubscribedSignals(): array
    {
        return [SIGTERM, SIGINT];
    }

    /**
     * Поднимает флаг остановки и не даёт консоли завершить процесс на полуслове.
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
