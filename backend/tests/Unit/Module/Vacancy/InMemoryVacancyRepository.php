<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy;

use App\Module\Vacancy\Domain\Vacancy;
use App\Module\Vacancy\Domain\VacancyRepositoryInterface;

/**
 * Хранилище вакансий в памяти для unit-тестов. Уникальность — по номеру вакансии на hh.ru.
 */
final class InMemoryVacancyRepository implements VacancyRepositoryInterface
{
    /** @var array<string, Vacancy> Вакансии по номеру на hh.ru */
    private array $vacanciesByHhId = [];

    /**
     * Сохраняет вакансию, если такого номера на hh.ru ещё не было.
     *
     * @param Vacancy $vacancy Вакансия
     * @return bool true, если вакансия новая и сохранена
     */
    #[\Override]
    public function insertIfNew(Vacancy $vacancy): bool
    {
        if (isset($this->vacanciesByHhId[$vacancy->hhVacancyId])) {
            return false;
        }
        $this->vacanciesByHhId[$vacancy->hhVacancyId] = $vacancy;

        return true;
    }

    /**
     * Оставляет номера, которых ещё нет в хранилище.
     *
     * @param list<string> $hhVacancyIds Номера вакансий на hh.ru
     * @return list<string> Неизвестные номера
     */
    #[\Override]
    public function filterUnknownHhIds(array $hhVacancyIds): array
    {
        return array_values(array_filter(
            $hhVacancyIds,
            fn (string $hhVacancyId): bool => !isset($this->vacanciesByHhId[$hhVacancyId]),
        ));
    }

    /**
     * Ищет вакансию по внутреннему идентификатору.
     *
     * @param string $vacancyId UUID вакансии
     * @return Vacancy Найденная вакансия
     * @throws \OutOfBoundsException Если вакансии нет
     */
    #[\Override]
    public function getById(string $vacancyId): Vacancy
    {
        foreach ($this->vacanciesByHhId as $vacancy) {
            if ($vacancy->id === $vacancyId) {
                return $vacancy;
            }
        }
        throw new \OutOfBoundsException('Вакансия не найдена');
    }

    /**
     * Все сохранённые вакансии.
     *
     * @return list<Vacancy> Вакансии в порядке добавления
     */
    public function all(): array
    {
        return array_values($this->vacanciesByHhId);
    }

    /**
     * Меняет кодовое слово вакансии.
     *
     * @param string $vacancyId UUID вакансии
     * @param string|null $codeWord Новое слово
     * @return void
     * @throws \OutOfBoundsException Если вакансии нет
     */
    #[\Override]
    public function updateCodeWord(string $vacancyId, ?string $codeWord): void
    {
        $vacancy = $this->getById($vacancyId);
        $this->vacanciesByHhId[$vacancy->hhVacancyId] = $vacancy->withCodeWord($codeWord);
    }
}
