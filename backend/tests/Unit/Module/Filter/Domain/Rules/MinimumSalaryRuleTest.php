<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\Rules\MinimumSalaryRule;
use App\Module\Vacancy\Domain\SalaryRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FilterSettingsFactory;
use Tests\Support\VacancyFactory;

/**
 * Тесты правила «наименьшая зарплата» (TZ 8.4.1).
 */
final class MinimumSalaryRuleTest extends TestCase
{
    /**
     * Случаи: [зарплата, порог, разрешены ли вакансии без зарплаты, ожидается ли отсев].
     *
     * @return iterable<string, array{SalaryRange, ?int, bool, bool}>
     */
    public static function salaryCases(): iterable
    {
        yield 'выше порога — проходит' => [new SalaryRange(150000, 200000, 'RUB'), 100000, true, false];
        yield 'ниже порога — отсев' => [new SalaryRange(50000, 80000, 'RUB'), 100000, true, true];
        yield 'порог не задан — проходит' => [new SalaryRange(10000, null, 'RUB'), null, true, false];
        yield 'не указана, разрешено — проходит' => [new SalaryRange(null, null, null), 100000, true, false];
        yield 'не указана, запрещено — отсев' => [new SalaryRange(null, null, null), 100000, false, true];
        yield 'не указана, запрещено, порога нет — отсев' => [new SalaryRange(null, null, null), null, false, true];
        yield 'валюта не рубль — не сравниваем, проходит' => [new SalaryRange(1000, 2000, 'USD'), 100000, true, false];
    }

    /**
     * Правило отсеивает вакансии по зарплате в соответствии с настройками.
     *
     * @param SalaryRange $salary Зарплата вакансии
     * @param int|null $minimum Порог владельца
     * @param bool $allowUnspecified Разрешены ли вакансии без зарплаты
     * @param bool $shouldReject Ожидается ли отсев
     * @return void
     */
    #[DataProvider('salaryCases')]
    public function testEvaluatesSalary(SalaryRange $salary, ?int $minimum, bool $allowUnspecified, bool $shouldReject): void
    {
        $verdict = (new MinimumSalaryRule())->evaluate(
            VacancyFactory::create(salary: $salary),
            FilterSettingsFactory::create(minSalary: $minimum, allowUnspecifiedSalary: $allowUnspecified),
        );

        self::assertSame($shouldReject, $verdict->isRejected());
        if ($shouldReject) {
            self::assertNotSame('', $verdict->reason);
        }
    }

    /**
     * Имя правила стабильно: оно попадает в причину отсева и в сводку.
     *
     * @return void
     */
    public function testNameIsStable(): void
    {
        self::assertSame('minimum_salary', (new MinimumSalaryRule())->name());
    }
}
