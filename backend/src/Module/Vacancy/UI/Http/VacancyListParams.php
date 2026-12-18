<?php

declare(strict_types=1);

namespace App\Module\Vacancy\UI\Http;

use App\Module\Vacancy\Application\VacancyListFilter;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Параметры списка вакансий: GET /vacancies?filter=all|passed|rejected&page=1&perPage=20.
 */
final readonly class VacancyListParams
{
    /** Наибольший размер страницы. */
    private const int MAX_PER_PAGE = 100;

    /**
     * @param VacancyListFilter $filter Фильтр списка
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы (1–100)
     */
    public function __construct(
        public VacancyListFilter $filter = VacancyListFilter::All,
        #[Assert\Positive]
        public int $page = 1,
        #[Assert\Range(min: 1, max: self::MAX_PER_PAGE)]
        public int $perPage = 20,
    ) {
    }
}
