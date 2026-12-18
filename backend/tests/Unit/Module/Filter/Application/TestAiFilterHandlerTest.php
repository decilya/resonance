<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\Application;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\TestAiFilterHandler;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAiVacancyFilter;
use Tests\Support\InMemoryFilterSettingsRepository;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\InMemoryVacancyRepository;

/**
 * Тесты пробной оценки вакансии моделью: решение модели возвращается как есть, вакансии нет — исключение.
 */
final class TestAiFilterHandlerTest extends TestCase
{
    /**
     * Модель вызывается один раз, её решение возвращается без изменений.
     *
     * @return void
     */
    public function testModelDecisionIsReturned(): void
    {
        $vacancies = new InMemoryVacancyRepository();
        $vacancy = VacancyFactory::create(hhVacancyId: 'tf-1');
        $vacancies->insertIfNew($vacancy);
        $model = new FakeAiVacancyFilter(new AiDecision(true, 77, 'подходит по стеку'));

        $decision = (new TestAiFilterHandler($model, $vacancies, new InMemoryFilterSettingsRepository()))->testAiFilter('owner-1', $vacancy->id);

        self::assertSame([true, 77, 'подходит по стеку'], [$decision->match, $decision->score, $decision->reason]);
        self::assertSame(1, $model->callCount);
    }

    /**
     * Несуществующая вакансия: исключение, модель не вызывается.
     *
     * @return void
     */
    public function testUnknownVacancyDoesNotCallModel(): void
    {
        $model = new FakeAiVacancyFilter(new AiDecision(true, 1, 'x'));

        try {
            (new TestAiFilterHandler($model, new InMemoryVacancyRepository(), new InMemoryFilterSettingsRepository()))->testAiFilter('owner-1', '018f0000-0000-7000-8000-00000000dead');
            self::fail('Ожидалось исключение');
        } catch (OutOfBoundsException) {
            self::assertSame(0, $model->callCount);
        }
    }
}
