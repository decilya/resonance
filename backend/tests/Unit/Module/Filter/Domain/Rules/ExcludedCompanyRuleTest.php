<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\Rules\ExcludedCompanyRule;
use PHPUnit\Framework\TestCase;
use Tests\Support\FilterSettingsFactory;
use Tests\Support\VacancyFactory;

/**
 * Тесты правила «исключённые компании» (TZ 8.4.6): по названию без учёта регистра или по номеру на hh.ru.
 */
final class ExcludedCompanyRuleTest extends TestCase
{
    /**
     * Компания из списка по названию отсеивается независимо от регистра.
     *
     * @return void
     */
    public function testRejectsCompanyByName(): void
    {
        $verdict = (new ExcludedCompanyRule())->evaluate(
            VacancyFactory::create(),
            FilterSettingsFactory::create(excludedCompanies: ['ооо ромашка']),
        );

        self::assertTrue($verdict->isRejected());
        self::assertStringContainsString('Ромашка', $verdict->reason);
    }

    /**
     * Компания из списка по номеру на hh.ru отсеивается, даже если название другое.
     *
     * @return void
     */
    public function testRejectsCompanyByHhId(): void
    {
        $verdict = (new ExcludedCompanyRule())->evaluate(
            VacancyFactory::create(companyHhId: '4242'),
            FilterSettingsFactory::create(excludedCompanies: ['4242']),
        );

        self::assertTrue($verdict->isRejected());
    }

    /**
     * Другая компания и пустой список не отсеиваются.
     *
     * @return void
     */
    public function testPassesOtherCompanyAndEmptyList(): void
    {
        $rule = new ExcludedCompanyRule();

        self::assertFalse($rule->evaluate(VacancyFactory::create(), FilterSettingsFactory::create(excludedCompanies: ['Другая']))->isRejected());
        self::assertFalse($rule->evaluate(VacancyFactory::create(), FilterSettingsFactory::create())->isRejected());
        self::assertSame('excluded_company', $rule->name());
    }
}
