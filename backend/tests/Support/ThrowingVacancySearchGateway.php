<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Vacancy\Application\VacancySearchGatewayInterface;
use App\Module\Vacancy\Application\VacancySearchPage;
use App\Module\Vacancy\Domain\Vacancy;
use Throwable;

/**
 * Поиск hh.ru для тестов, который всегда падает заданным исключением: проверка сопоставления неудач с исходами сообщения.
 */
final class ThrowingVacancySearchGateway implements VacancySearchGatewayInterface
{
    /**
     * @param Throwable $failure Что бросать при любом обращении
     */
    public function __construct(private readonly Throwable $failure)
    {
    }

    /**
     * Бросает заданное исключение.
     *
     * @param string $queryText Текст запроса
     * @param int $pageNumber Номер страницы
     * @return VacancySearchPage Не возвращается
     * @throws Throwable Всегда
     */
    #[\Override]
    public function searchPage(string $queryText, int $pageNumber): VacancySearchPage
    {
        throw $this->failure;
    }

    /**
     * Бросает заданное исключение.
     *
     * @param string $hhVacancyId Номер вакансии
     * @return Vacancy Не возвращается
     * @throws Throwable Всегда
     */
    #[\Override]
    public function fetchDetails(string $hhVacancyId): Vacancy
    {
        throw $this->failure;
    }
}
