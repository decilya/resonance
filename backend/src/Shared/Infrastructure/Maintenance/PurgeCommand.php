<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Maintenance;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Ежедневная очистка: опубликованные исходящие события старше 7 дней и журнал действий старше 90 дней.
 * Пометки «плохое письмо» — это набор эталонов для ночного прогона, поэтому они не удаляются.
 */
#[AsCommand(name: 'app:maintenance:purge', description: 'Удаляет устаревшие исходящие события и записи журнала')]
final class PurgeCommand extends Command
{
    /** Сколько дней хранятся опубликованные исходящие события. */
    private const OUTBOX_RETENTION_DAYS = 7;

    /** Сколько дней хранится журнал действий. */
    private const AGENT_LOG_RETENTION_DAYS = 90;

    /**
     * @param RetentionRepository $retention Очистка в базе
     */
    public function __construct(private readonly RetentionRepository $retention)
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
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('Удалено исходящих событий: %d', $this->retention->purgePublishedOutbox(self::OUTBOX_RETENTION_DAYS)));
        $output->writeln(sprintf('Удалено записей журнала: %d', $this->retention->purgeAgentLog(self::AGENT_LOG_RETENTION_DAYS)));

        return Command::SUCCESS;
    }
}
