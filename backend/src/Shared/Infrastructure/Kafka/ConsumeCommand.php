<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Kafka;

use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Долгоживущий получатель группы: app:consume vacancy-parser. Выходит по сигналу остановки (после доработки текущего
 * сообщения) или по плановой переработке; контейнер поднимает его заново (TZ 5.3).
 */
#[AsCommand(name: 'app:consume', description: 'Запускает получателя Kafka для группы (vacancy-parser, vacancy-filter, ...)')]
final class ConsumeCommand extends Command implements SignalableCommandInterface
{
    /**
     * @param ConsumerLoopFactory $factory Фабрика циклов получателей
     * @param LoggerInterface $logger Журнал
     * @param RequestedStopSignal $stopSignal Флаг остановки, общий с циклом получателя
     */
    public function __construct(
        private readonly ConsumerLoopFactory $factory,
        private readonly LoggerInterface $logger,
        private readonly RequestedStopSignal $stopSignal,
    ) {
        parent::__construct();
    }

    /**
     * Описывает аргумент «группа».
     *
     * @return void
     */
    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('group', InputArgument::REQUIRED, 'Имя группы получателей');
    }

    /**
     * Запускает цикл группы и пишет в журнал причину выхода.
     *
     * @param InputInterface $input Ввод команды
     * @param OutputInterface $output Вывод в консоль
     * @return int Код завершения
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $groupArgument = $input->getArgument('group');
        $group = is_string($groupArgument) ? $groupArgument : '';

        try {
            $loop = $this->factory->createForGroup($group);
        } catch (InvalidArgumentException) {
            $output->writeln(sprintf('Неизвестная группа «%s». Доступные: %s', $group, implode(', ', $this->factory->groups())));

            return Command::INVALID;
        }

        $report = $loop->run();
        $this->logger->info('Получатель завершил работу', ['group' => $group, 'reason' => $report->exitReason, 'processed' => $report->processedCount]);

        return Command::SUCCESS;
    }

    /**
     * Сигналы, которые команда обрабатывает сама: остановка без потери текущего сообщения.
     *
     * @return list<int> SIGTERM и SIGINT
     */
    #[\Override]
    public function getSubscribedSignals(): array
    {
        return [SIGTERM, SIGINT];
    }

    /**
     * Поднимает флаг остановки и не даёт консоли завершить процесс: цикл выйдет сам после текущего сообщения.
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
