<?php

declare(strict_types=1);

namespace App\Module\Auth\UI\Console;

use App\Module\Auth\Application\RotateEncryptionKeyHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Команда ротации ключа шифрования сессий.
 */
#[AsCommand(name: 'app:hh:rotate-encryption-key', description: 'Перешифровывает сессии hh новым ключом')]
final class RotateEncryptionKeyCommand extends Command
{
    private RotateEncryptionKeyHandler $handler;

    public function __construct(RotateEncryptionKeyHandler $handler)
    {
        $this->handler = $handler;
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->handler->handle();
        $output->writeln(sprintf('Перешифровано сессий: %d', $count));

        return Command::SUCCESS;
    }
}
