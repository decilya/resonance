<?php

declare(strict_types=1);

namespace App\Module\Auth\UI\Console;

use App\Module\Auth\Application\RotateEncryptionKeyHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Консольная команда ротации ключа шифрования сессий hh.ru.
 *
 * Запускается вручную после смены HH_ENCRYPTION_KEY; тонкая обёртка над обработчиком.
 */
#[AsCommand(name: 'app:hh:rotate-encryption-key', description: 'Перешифровывает сессии hh новым ключом')]
final class RotateEncryptionKeyCommand extends Command
{
    /**
     * @param RotateEncryptionKeyHandler $rotation Обработчик ротации
     */
    public function __construct(private readonly RotateEncryptionKeyHandler $rotation)
    {
        parent::__construct();
    }

    /**
     * Выполняет ротацию и сообщает, сколько сессий перешифровано.
     *
     * @param InputInterface $input Ввод команды (не используется)
     * @param OutputInterface $output Вывод в консоль
     * @return int Код завершения команды
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('Перешифровано сессий: %d', $this->rotation->rotateAll()));

        return Command::SUCCESS;
    }
}
