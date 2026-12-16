<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Vacancy\Domain\SalaryRange;
use App\Module\Vacancy\Domain\Vacancy;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Фабрика вакансий для тестов: разумные значения по умолчанию, переопределяется по необходимости.
 */
final class VacancyFactory
{
    /**
     * Собирает вакансию для теста.
     *
     * @param string $hhVacancyId Номер вакансии на hh.ru
     * @param string $description Описание вакансии
     * @param SalaryRange|null $salary Зарплата; по умолчанию 150–250 тыс. рублей
     * @param string|null $city Город
     * @param string|null $workFormat Формат работы: remote, office, hybrid
     * @param string|null $employment Занятость: full, part
     * @param string|null $companyHhId Номер работодателя на hh.ru
     * @param string $title Название вакансии
     * @return Vacancy Готовая вакансия
     */
    public static function create(
        string $hhVacancyId = '100500',
        string $description = 'Ищем PHP-разработчика.',
        ?SalaryRange $salary = null,
        ?string $city = 'Москва',
        ?string $workFormat = 'remote',
        ?string $employment = 'full',
        ?string $companyHhId = '77',
        string $title = 'PHP-разработчик',
    ): Vacancy {
        return new Vacancy(
            Uuid::v7()->toRfc4122(),
            $hhVacancyId,
            $title,
            $description,
            'ООО Ромашка',
            $companyHhId,
            $salary ?? new SalaryRange(150000, 250000, 'RUB'),
            $city,
            $workFormat,
            $employment,
            'https://hh.ru/vacancy/' . $hhVacancyId,
            null,
            new DateTimeImmutable('2026-12-16T09:00:00+00:00'),
        );
    }
}
