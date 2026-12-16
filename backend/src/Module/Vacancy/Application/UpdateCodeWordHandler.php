<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use App\Module\Vacancy\Domain\VacancyRepositoryInterface;

/**
 * Сохраняет кодовое слово, исправленное владельцем для конкретной вакансии.
 */
final class UpdateCodeWordHandler
{
    /**
     * @param VacancyRepositoryInterface $vacancies Хранилище вакансий
     */
    public function __construct(private readonly VacancyRepositoryInterface $vacancies)
    {
    }

    /**
     * Сохраняет слово; пустое после обрезки пробелов означает «слова нет» и хранится как null.
     *
     * @param UpdateCodeWordCommand $command Вакансия и новое слово
     * @return UpdateCodeWordResult Сохранённое слово
     * @throws \OutOfBoundsException Если вакансии нет
     */
    public function updateCodeWord(UpdateCodeWordCommand $command): UpdateCodeWordResult
    {
        $trimmedCodeWord = $command->codeWord === null ? '' : trim($command->codeWord);
        $codeWord = $trimmedCodeWord === '' ? null : $trimmedCodeWord;

        $this->vacancies->updateCodeWord($command->vacancyId, $codeWord);

        return new UpdateCodeWordResult($codeWord);
    }
}
