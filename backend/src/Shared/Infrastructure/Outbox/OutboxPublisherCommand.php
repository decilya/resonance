<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

use App\Shared\Domain\ClockInterface;
use App\Shared\Domain\HeartbeatReporterInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Долгоживущий процесс-отправитель исходящих событий: раз в секунду берёт пачку и шлёт в Kafka.
 *
 * Пишет сердцебиение и планово завершается по времени или числу сообщений
 * (TZ 5.3, п. 7): контейнер поднимает процесс заново, это защищает от утечек нативного клиента.
 * Опция --once нужна для ручного запуска и проверок.
 */
#[AsCommand(name: 'app:outbox:publish', description: 'Отправляет накопленные исходящие события в Kafka')]
final class OutboxPublisherCommand extends Command
{
    /** Имя процесса в сердцебиении. */
    private const string HEARTBEAT_NAME = 'outbox-publisher';

    /** Пауза между проходами, микросекунд (1 секунда). */
    private const POLL_INTERVAL_MICROSECONDS = 1_000_000;

    /** Плановое завершение по времени, секунд. */
    private const int MAX_RUNTIME_SECONDS = 3600;

    /** Плановое завершение по числу отправленных сообщений. */
    private const int MAX_MESSAGES = 500;

    /**
     * @param OutboxBatchPublisher $batchPublisher Один проход по пачке
     * @param HeartbeatReporterInterface $heartbeat Сердцебиение процесса
     * @param ClockInterface $clock Часы для отсчёта времени работы
     * @param LoggerInterface $logger Журнал
     */
    public function __construct(
        private readonly OutboxBatchPublisher $batchPublisher,
        private readonly HeartbeatReporterInterface $heartbeat,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    /**
     * Настраивает опцию однократного запуска.
     *
     * @return void
     */
    #[\Override]
    protected function configure(): void
    {
        $this->addOption('once', null, InputOption::VALUE_NONE, 'Обработать одну пачку и завершиться');
    }

    /**
     * Крутит цикл отправки до планового завершения.
     *
     * @param InputInterface $input Ввод команды
     * @param OutputInterface $output Вывод в консоль
     * @return int Код завершения
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $startedAt = $this->clock->now()->getTimestamp();
        $publishedTotal = 0;

        do {
            $this->heartbeat->beat(self::HEARTBEAT_NAME);
            $report = $this->batchPublisher->publishPendingBatch();
            $publishedTotal += $report->publishedCount;
            if ($report->publishedCount + $report->failedCount + $report->parkedCount > 0) {
                $this->logger->info('Проход отправителя событий', [
                    'published' => $report->publishedCount,
                    'failed' => $report->failedCount,
                    'parked' => $report->parkedCount,
                ]);
            }

            if ($input->getOption('once') === true) {
                return Command::SUCCESS;
            }
            usleep(self::POLL_INTERVAL_MICROSECONDS);
        } while (
            $publishedTotal < self::MAX_MESSAGES
            && $this->clock->now()->getTimestamp() - $startedAt < self::MAX_RUNTIME_SECONDS
        );

        $this->logger->info('Плановое завершение отправителя событий', ['published' => $publishedTotal]);

        return Command::SUCCESS;
    }
}
