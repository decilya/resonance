<?php

declare(strict_types=1);

namespace App\Module\Reply\UI\Console;

use App\Module\Reply\Application\RetryReplyCommand;
use App\Module\Reply\Application\RetryReplyHandler;
use App\Module\Reply\Application\RetryReplyStatus;
use App\Shared\Domain\OwnerProviderInterface;
use OutOfBoundsException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Ручной повтор отклика из консоли: app:reply:retry {replyId}. То же действие, что кнопка «повторить» в интерфейсе:
 * отклик возвращается в очередь и отправка запускается заново.
 */
#[AsCommand(name: 'app:reply:retry', description: 'Возвращает отклик в состоянии «ошибка» или «предел» в очередь отправки')]
final class RetryReplyConsoleCommand extends Command
{
    /**
     * @param RetryReplyHandler $retryReply Обработчик ручного повтора
     * @param OwnerProviderInterface $owner Владелец системы
     */
    public function __construct(
        private readonly RetryReplyHandler $retryReply,
        private readonly OwnerProviderInterface $owner,
    ) {
        parent::__construct();
    }

    /**
     * Описывает аргумент «номер отклика».
     *
     * @return void
     */
    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('replyId', InputArgument::REQUIRED, 'UUID отклика');
    }

    /**
     * Повторяет отклик и сообщает итог.
     *
     * @param InputInterface $input Ввод команды
     * @param OutputInterface $output Вывод в консоль
     * @return int Код завершения
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $replyIdArgument = $input->getArgument('replyId');

        try {
            $retryResult = $this->retryReply->retryReply(new RetryReplyCommand($this->owner->ownerId(), is_string($replyIdArgument) ? $replyIdArgument : ''));
        } catch (OutOfBoundsException $missingReply) {
            $output->writeln($missingReply->getMessage());

            return Command::FAILURE;
        }

        if ($retryResult->status === RetryReplyStatus::NotRetryable) {
            $output->writeln('Повторить можно только отклик в состоянии «ошибка» или «предел»');

            return Command::FAILURE;
        }

        $output->writeln('Отклик возвращён в очередь, отправка запущена');

        return Command::SUCCESS;
    }
}
