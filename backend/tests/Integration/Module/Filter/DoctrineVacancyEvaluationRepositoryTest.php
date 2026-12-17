<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Filter;

use App\Module\Filter\Domain\VacancyEvaluation;
use App\Module\Filter\Infrastructure\DoctrineVacancyEvaluationRepository;
use App\Module\Vacancy\Infrastructure\DoctrineVacancyRepository;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\VacancyFactory;

/**
 * Интеграционный тест хранилища оценок: уникальный ключ «вакансия + пользователь» (TZ 5.3, п. 4).
 */
final class DoctrineVacancyEvaluationRepositoryTest extends IntegrationTestCase
{
    /**
     * Вторая оценка той же пары не вставляется, и первая остаётся нетронутой.
     *
     * @return void
     */
    public function testSecondEvaluationOfSamePairIsIgnored(): void
    {
        $vacancy = VacancyFactory::create('ev-' . bin2hex(random_bytes(4)));
        (new DoctrineVacancyRepository($this->connection))->insertIfNew($vacancy);
        $userId = $this->insertUser();
        $repository = new DoctrineVacancyEvaluationRepository($this->connection);

        $first = $repository->insertIfNew(new VacancyEvaluation(Uuid::v7()->toRfc4122(), $vacancy->id, $userId, true, null, true, 80, 'ок'));
        $second = $repository->insertIfNew(new VacancyEvaluation(Uuid::v7()->toRfc4122(), $vacancy->id, $userId, false, 'city: не тот город', null, null, null));

        self::assertTrue($first);
        self::assertFalse($second);
        self::assertSame(1, $this->fetchInteger("SELECT COUNT(*) FROM vacancy_evaluations WHERE vacancy_id = '" . $vacancy->id . "'"));
        self::assertSame(80, $this->fetchInteger("SELECT ai_score FROM vacancy_evaluations WHERE vacancy_id = '" . $vacancy->id . "'"));
    }

    /**
     * Удаление снимает оценку только своей пары, после него пару можно оценить заново.
     *
     * @return void
     */
    public function testDeleteRemovesOnlyThePairAndAllowsReevaluation(): void
    {
        $vacancy = VacancyFactory::create('ev-' . bin2hex(random_bytes(4)));
        (new DoctrineVacancyRepository($this->connection))->insertIfNew($vacancy);
        $userId = $this->insertUser();
        $otherUserId = $this->insertUser();
        $repository = new DoctrineVacancyEvaluationRepository($this->connection);
        $repository->insertIfNew(new VacancyEvaluation(Uuid::v7()->toRfc4122(), $vacancy->id, $userId, false, 'stop_word: стартап', null, null, null));
        $repository->insertIfNew(new VacancyEvaluation(Uuid::v7()->toRfc4122(), $vacancy->id, $otherUserId, true, null, true, 70, 'ок'));

        $repository->delete($vacancy->id, $userId);

        self::assertNull($repository->find($vacancy->id, $userId));
        self::assertNotNull($repository->find($vacancy->id, $otherUserId));
        self::assertTrue($repository->insertIfNew(new VacancyEvaluation(Uuid::v7()->toRfc4122(), $vacancy->id, $userId, true, null, true, 90, 'теперь подходит')));
    }
}
