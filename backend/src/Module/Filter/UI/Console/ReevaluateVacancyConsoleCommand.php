<?php

declare(strict_types=1);

namespace App\Module\Filter\UI\Console;

use App\Module\Filter\Application\AiFilterResponseInvalidException;
use App\Module\Filter\Application\AiFilterUnavailableException;
use App\Module\Filter\Application\ReevaluateVacancyCommand;
use App\Module\Filter\Application\ReevaluateVacancyHandler;
use OutOfBoundsException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Ручная повторная оценка вакансии: app:vacancy:reevaluate {vacancyId}. Нужна после смены настроек отбора
 * или исправления модели, когда вакансию уже оценивали.
 */
#[AsCommand(name: 'app:vacancy:reevaluate', description: 'Оценивает вакансию заново по текущим настройкам отбора')]
final class ReevaluateVacancyConsoleCommand extends Command
{
    /**
     * @param ReevaluateVacancyHandler $reevaluate Обработчик повторной оценки
     */
    public function __construct(private readonly ReevaluateVacancyHandler $reevaluate)
    {
        parent::__construct();
    }

    /**
     * Описывает аргумент «номер вакансии».
     *
     * @return void
     */
    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('vacancyId', InputArgument::REQUIRED, 'UUID вакансии');
    }

    /**
     * Оценивает вакансию заново и показывает итог.
     *
     * @param InputInterface $input Ввод команды
     * @param OutputInterface $output Вывод в консоль
     * @return int Код завершения
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $vacancyIdArgument = $input->getArgument('vacancyId');

        try {
            $filterResult = $this->reevaluate->reevaluate(new ReevaluateVacancyCommand(is_string($vacancyIdArgument) ? $vacancyIdArgument : ''));
        } catch (OutOfBoundsException $missingVacancy) {
            $output->writeln($missingVacancy->getMessage());

            return Command::FAILURE;
        } catch (AiFilterUnavailableException | AiFilterResponseInvalidException $modelFailure) {
            $output->writeln('Оценка моделью не удалась, повторите команду: ' . $modelFailure->getMessage());

            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            '%s (%s): %s',
            $filterResult->passed ? 'Вакансия прошла отбор' : 'Вакансия отсеяна',
            $filterResult->stage,
            $filterResult->reason,
        ));

        return Command::SUCCESS;
    }
}
