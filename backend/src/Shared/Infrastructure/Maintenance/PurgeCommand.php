<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Maintenance;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Ручной запуск ежедневной очистки (планировщик делает то же самое в 04:00 по Москве).
 */
#[AsCommand(name: 'app:maintenance:purge', description: 'Удаляет устаревшие исходящие события и записи журнала')]
final class PurgeCommand extends Command
{
    /**
     * @param ExpiredDataPurger $purger Очистка устаревших данных
     */
    public function __construct(private readonly ExpiredDataPurger $purger)
    {
        parent::__construct();
    }

    /**
     * Выполняет очистку и сообщает, сколько строк удалено.
     *
     * @param InputInterface $input Ввод команды (не используется)
     * @param OutputInterface $output Вывод в консоль
     * @return int Код завершения
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->purger->purge();
        $output->writeln(sprintf('Удалено исходящих событий: %d', $report->outboxEvents));
        $output->writeln(sprintf('Удалено записей журнала: %d', $report->logEntries));

        return Command::SUCCESS;
    }
}
