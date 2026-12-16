<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy;

use App\Module\Vacancy\Application\VacancySearchGatewayInterface;
use App\Module\Vacancy\Application\VacancySearchPage;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Заготовка поиска hh.ru для unit-тестов: отдаёт заранее заданные вакансии постранично.
 */
final class FakeVacancySearchGateway implements VacancySearchGatewayInterface
{
    /** @var array<string, list<Vacancy>> Вакансии по тексту запроса */
    private array $vacanciesByQuery = [];

    /** @var array<string, int> Размер страницы по тексту запроса */
    private array $pageSizeByQuery = [];

    /** @var list<string> Номера вакансий, чьи описания запрашивались */
    public array $fetchedDetailIds = [];

    /**
     * Задаёт выдачу на запрос.
     *
     * @param string $queryText Текст поискового запроса
     * @param list<Vacancy> $vacancies Вакансии в порядке выдачи
     * @param int $pageSize Сколько вакансий на странице
     * @return void
     */
    public function publish(string $queryText, array $vacancies, int $pageSize = 100): void
    {
        $this->vacanciesByQuery[$queryText] = $vacancies;
        $this->pageSizeByQuery[$queryText] = $pageSize;
    }

    /**
     * Отдаёт страницу выдачи.
     *
     * @param string $queryText Текст поискового запроса
     * @param int $pageNumber Номер страницы с нуля
     * @return VacancySearchPage Номера вакансий страницы и число страниц
     */
    #[\Override]
    public function searchPage(string $queryText, int $pageNumber): VacancySearchPage
    {
        $vacancies = $this->vacanciesByQuery[$queryText] ?? [];
        $pageSize = $this->pageSizeByQuery[$queryText] ?? 100;
        $pageVacancies = array_slice($vacancies, $pageNumber * $pageSize, $pageSize);

        return new VacancySearchPage(
            array_map(static fn (Vacancy $vacancy): string => $vacancy->hhVacancyId, $pageVacancies),
            max(1, (int) ceil(count($vacancies) / $pageSize)),
        );
    }

    /**
     * Отдаёт полное описание вакансии.
     *
     * @param string $hhVacancyId Номер вакансии на hh.ru
     * @return Vacancy Вакансия с описанием
     */
    #[\Override]
    public function fetchDetails(string $hhVacancyId): Vacancy
    {
        $this->fetchedDetailIds[] = $hhVacancyId;
        foreach ($this->vacanciesByQuery as $vacancies) {
            foreach ($vacancies as $vacancy) {
                if ($vacancy->hhVacancyId === $hhVacancyId) {
                    return $vacancy;
                }
            }
        }
        throw new \OutOfBoundsException('Вакансия не найдена в заготовке');
    }
}
