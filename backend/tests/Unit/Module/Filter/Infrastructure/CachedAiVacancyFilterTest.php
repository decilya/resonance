<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\Infrastructure;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiFilterUnavailableException;
use App\Module\Filter\Infrastructure\CachedAiVacancyFilter;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAiVacancyFilter;
use Tests\Support\InMemoryAiDecisionCache;
use Tests\Support\ThrowingAiVacancyFilter;
use Tests\Support\VacancyFactory;

/**
 * Тесты суточного кэша оценки моделью (TZ 8.5.6): та же вакансия при тех же правилах не вызывает модель второй раз,
 * смена правил или другая вакансия — вызывает, сбой модели не кэшируется.
 */
final class CachedAiVacancyFilterTest extends TestCase
{
    /**
     * Повторная оценка той же вакансии при тех же правилах берётся из кэша: модель вызвана один раз.
     *
     * @return void
     */
    public function testSameVacancyAndRulesCallModelOnce(): void
    {
        $model = new FakeAiVacancyFilter(new AiDecision(true, 80, 'подходит'));
        $filter = new CachedAiVacancyFilter($model, new InMemoryAiDecisionCache());
        $vacancy = VacancyFactory::create(hhVacancyId: 'c-1');

        $first = $filter->evaluate($vacancy, 'ищу удалёнку');
        $second = $filter->evaluate($vacancy, 'ищу удалёнку');

        self::assertSame(1, $model->callCount);
        self::assertSame([80, 'подходит'], [$second->score, $second->reason]);
        self::assertSame($first->match, $second->match);
    }

    /**
     * Другие правила или другая вакансия — новое обращение к модели.
     *
     * @return void
     */
    public function testChangedRulesOrOtherVacancyCallModelAgain(): void
    {
        $model = new FakeAiVacancyFilter(new AiDecision(true, 80, 'подходит'));
        $filter = new CachedAiVacancyFilter($model, new InMemoryAiDecisionCache());
        $vacancy = VacancyFactory::create(hhVacancyId: 'c-2');

        $filter->evaluate($vacancy, 'правила A');
        $filter->evaluate($vacancy, 'правила B');
        $filter->evaluate(VacancyFactory::create(hhVacancyId: 'c-3'), 'правила A');

        self::assertSame(3, $model->callCount);
    }

    /**
     * Сбой модели пробрасывается и в кэш не попадает: следующая попытка снова идёт к модели.
     *
     * @return void
     */
    public function testModelFailureIsNotCached(): void
    {
        $cache = new InMemoryAiDecisionCache();
        $vacancy = VacancyFactory::create(hhVacancyId: 'c-4');

        try {
            (new CachedAiVacancyFilter(new ThrowingAiVacancyFilter(new AiFilterUnavailableException('таймаут')), $cache))->evaluate($vacancy, 'правила');
            self::fail('Ожидалось исключение');
        } catch (AiFilterUnavailableException) {
            $recovered = new FakeAiVacancyFilter(new AiDecision(false, 10, 'не подходит'));
            $decision = (new CachedAiVacancyFilter($recovered, $cache))->evaluate($vacancy, 'правила');

            self::assertSame(1, $recovered->callCount);
            self::assertFalse($decision->match);
        }
    }
}
