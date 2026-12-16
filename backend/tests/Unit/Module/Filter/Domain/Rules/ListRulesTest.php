<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\Rules\CityRule;
use App\Module\Filter\Domain\Rules\EmploymentRule;
use App\Module\Filter\Domain\Rules\WorkFormatRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FilterSettingsFactory;
use Tests\Support\VacancyFactory;

/**
 * Тесты правил «город», «формат работы», «занятость» (TZ 8.4.2–8.4.4):
 * пустой список означает «любой», сравнение без учёта регистра.
 */
final class ListRulesTest extends TestCase
{
    /**
     * Случаи для города: [город вакансии, список владельца, отсев].
     *
     * @return iterable<string, array{?string, list<string>, bool}>
     */
    public static function cityCases(): iterable
    {
        yield 'пустой список — любой город' => ['Омск', [], false];
        yield 'город в списке' => ['Москва', ['Москва', 'Казань'], false];
        yield 'регистр не важен' => ['москва', ['Москва'], false];
        yield 'города нет в списке' => ['Омск', ['Москва', 'Казань'], true];
        yield 'город неизвестен — решает модель, не отсеиваем' => [null, ['Москва'], false];
    }

    /**
     * Случаи для формата работы: [формат вакансии, список владельца, отсев].
     *
     * @return iterable<string, array{?string, list<string>, bool}>
     */
    public static function workFormatCases(): iterable
    {
        yield 'пустой список — любой формат' => ['office', [], false];
        yield 'формат в списке' => ['remote', ['remote', 'hybrid'], false];
        yield 'формата нет в списке' => ['office', ['remote'], true];
        yield 'формат неизвестен — не отсеиваем' => [null, ['remote'], false];
    }

    /**
     * Случаи для занятости: [занятость вакансии, список владельца, отсев].
     *
     * @return iterable<string, array{?string, list<string>, bool}>
     */
    public static function employmentCases(): iterable
    {
        yield 'пустой список — любая занятость' => ['part', [], false];
        yield 'занятость в списке' => ['full', ['full'], false];
        yield 'занятости нет в списке' => ['part', ['full'], true];
        yield 'занятость неизвестна — не отсеиваем' => [null, ['full'], false];
    }

    /**
     * Город проверяется по списку владельца.
     *
     * @param string|null $vacancyCity Город вакансии
     * @param list<string> $allowedCities Города владельца
     * @param bool $shouldReject Ожидается ли отсев
     * @return void
     */
    #[DataProvider('cityCases')]
    public function testCityRule(?string $vacancyCity, array $allowedCities, bool $shouldReject): void
    {
        $verdict = (new CityRule())->evaluate(
            VacancyFactory::create(city: $vacancyCity),
            FilterSettingsFactory::create(cities: $allowedCities),
        );

        self::assertSame($shouldReject, $verdict->isRejected());
    }

    /**
     * Формат работы проверяется по списку владельца.
     *
     * @param string|null $vacancyFormat Формат вакансии
     * @param list<string> $allowedFormats Форматы владельца
     * @param bool $shouldReject Ожидается ли отсев
     * @return void
     */
    #[DataProvider('workFormatCases')]
    public function testWorkFormatRule(?string $vacancyFormat, array $allowedFormats, bool $shouldReject): void
    {
        $verdict = (new WorkFormatRule())->evaluate(
            VacancyFactory::create(workFormat: $vacancyFormat),
            FilterSettingsFactory::create(workFormats: $allowedFormats),
        );

        self::assertSame($shouldReject, $verdict->isRejected());
    }

    /**
     * Занятость проверяется по списку владельца.
     *
     * @param string|null $vacancyEmployment Занятость вакансии
     * @param list<string> $allowedEmployment Виды занятости владельца
     * @param bool $shouldReject Ожидается ли отсев
     * @return void
     */
    #[DataProvider('employmentCases')]
    public function testEmploymentRule(?string $vacancyEmployment, array $allowedEmployment, bool $shouldReject): void
    {
        $verdict = (new EmploymentRule())->evaluate(
            VacancyFactory::create(employment: $vacancyEmployment),
            FilterSettingsFactory::create(employmentTypes: $allowedEmployment),
        );

        self::assertSame($shouldReject, $verdict->isRejected());
    }

    /**
     * Имена правил стабильны.
     *
     * @return void
     */
    public function testNamesAreStable(): void
    {
        self::assertSame('city', (new CityRule())->name());
        self::assertSame('work_format', (new WorkFormatRule())->name());
        self::assertSame('employment', (new EmploymentRule())->name());
    }
}
