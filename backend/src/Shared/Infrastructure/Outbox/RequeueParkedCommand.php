<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Ручной разбор припаркованных исходящих событий: после устранения причины сбоя возвращает их
 * в очередь на отправку (сбрасывает счётчик попыток). См. «Порядок действий при неполадках».
 */
#[AsCommand(name: 'app:outbox:requeue-parked', description: 'Возвращает припаркованные исходящие события в очередь отправки')]
final class RequeueParkedCommand extends Command
{
    /**
     * @param LeaseClaimRepository $claims Хранилище исходящих событий
     */
    public function __construct(private readonly LeaseClaimRepository $claims)
    {
        parent::__construct();
    }

    /**
     * Возвращает припаркованные события и сообщает их число.
     *
     * @param InputInterface $input Ввод команды (не используется)
     * @param OutputInterface $output Вывод в консоль
     * @return int Код завершения
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('Возвращено в очередь: %d', $this->claims->requeueParked()));

        return Command::SUCCESS;
    }
}
