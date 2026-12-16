<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Vacancy;

use App\Module\Filter\Domain\VacancyEvaluation;
use App\Module\Filter\Infrastructure\DoctrineVacancyEvaluationRepository;
use App\Module\Vacancy\Application\VacancyEvaluationState;
use App\Module\Vacancy\Application\VacancyListFilter;
use App\Module\Vacancy\Infrastructure\DbalVacancyReadModel;
use App\Module\Vacancy\Infrastructure\DoctrineVacancyRepository;
use OutOfBoundsException;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\VacancyFactory;

/**
 * Интеграционные тесты чтения вакансий с оценками владельца против PostgreSQL.
 */
final class DbalVacancyReadModelTest extends IntegrationTestCase
{
    private string $userId;

    private DbalVacancyReadModel $readModel;

    private DoctrineVacancyRepository $vacancies;

    private DoctrineVacancyEvaluationRepository $evaluations;

    /**
     * Очищает вакансии (список общий для всех) и создаёт владельца.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection->executeStatement('DELETE FROM vacancies');
        $this->userId = $this->insertUser();
        $this->readModel = new DbalVacancyReadModel($this->connection);
        $this->vacancies = new DoctrineVacancyRepository($this->connection);
        $this->evaluations = new DoctrineVacancyEvaluationRepository($this->connection);
    }

    /**
     * Фильтры списка делят вакансии на прошедшие, отсеянные и неоценённые.
     *
     * @return void
     */
    public function testFiltersSplitPassedAndRejected(): void
    {
        $passedId = $this->createVacancy('p1', true, null, null);
        $this->createVacancy('p2', true, null, true);
        $rejectedByRule = $this->createVacancy('r1', false, 'city: Город «Омск»', null);
        $this->createVacancy('r2', true, null, false);
        $this->vacancies->insertIfNew(VacancyFactory::create('pending'));

        self::assertSame(5, $this->readModel->list($this->userId, VacancyListFilter::All, 1, 20)->total);
        self::assertSame(2, $this->readModel->list($this->userId, VacancyListFilter::Passed, 1, 20)->total);
        self::assertSame(2, $this->readModel->list($this->userId, VacancyListFilter::Rejected, 1, 20)->total);

        $details = $this->readModel->get($this->userId, $rejectedByRule);
        self::assertSame(VacancyEvaluationState::Rejected, $details->summary->evaluationState);
        self::assertSame('city: Город «Омск»', $details->summary->evaluationReason);
        self::assertSame(VacancyEvaluationState::Passed, $this->readModel->get($this->userId, $passedId)->summary->evaluationState);
    }

    /**
     * Постраничная выдача: размер страницы и смещение соблюдаются, общее число не зависит от страницы.
     *
     * @return void
     */
    public function testPaginationAndPendingState(): void
    {
        for ($number = 1; $number <= 3; ++$number) {
            $this->vacancies->insertIfNew(VacancyFactory::create('pg-' . $number));
        }

        $secondPage = $this->readModel->list($this->userId, VacancyListFilter::All, 2, 2);

        self::assertCount(1, $secondPage->items);
        self::assertSame(3, $secondPage->total);
        self::assertSame(VacancyEvaluationState::Pending, $secondPage->items[0]->evaluationState);
        self::assertNull($secondPage->items[0]->evaluationReason);
    }

    /**
     * Карточка содержит описание и формат работы; у чужой оценки владелец её не видит.
     *
     * @return void
     */
    public function testDetailsHaveDescriptionAndOwnEvaluationOnly(): void
    {
        $vacancyId = $this->createVacancy('d1', true, null, true);
        $otherUserId = $this->insertUser();

        $mine = $this->readModel->get($this->userId, $vacancyId);
        $foreign = $this->readModel->get($otherUserId, $vacancyId);

        self::assertSame('Ищем PHP-разработчика.', $mine->description);
        self::assertSame('remote', $mine->workFormat);
        self::assertSame(VacancyEvaluationState::Passed, $mine->summary->evaluationState);
        self::assertSame(VacancyEvaluationState::Pending, $foreign->summary->evaluationState);
    }

    /**
     * Неизвестная вакансия — исключение «не найдено».
     *
     * @return void
     */
    public function testMissingVacancyThrows(): void
    {
        $this->expectException(OutOfBoundsException::class);

        $this->readModel->get($this->userId, '018f0000-0000-7000-8000-0000000000ff');
    }

    /**
     * Правка кодового слова сохраняется; для неизвестной вакансии — исключение.
     *
     * @return void
     */
    public function testUpdateCodeWordInRepository(): void
    {
        $vacancy = VacancyFactory::create('cw-' . bin2hex(random_bytes(3)));
        $this->vacancies->insertIfNew($vacancy);

        $this->vacancies->updateCodeWord($vacancy->id, 'Радуга');
        self::assertSame('Радуга', $this->vacancies->getById($vacancy->id)->codeWord);
        $this->vacancies->updateCodeWord($vacancy->id, null);
        self::assertNull($this->vacancies->getById($vacancy->id)->codeWord);

        $this->expectException(OutOfBoundsException::class);
        $this->vacancies->updateCodeWord('018f0000-0000-7000-8000-0000000000ff', 'x');
    }

    /**
     * Создаёт вакансию с оценкой владельца.
     *
     * @param string $hhVacancyId Номер на hh.ru
     * @param bool $hardPassed Прошла ли простые правила
     * @param string|null $hardReason Причина отсева правилом
     * @param bool|null $aiMatch Решение модели
     * @return string UUID вакансии
     */
    private function createVacancy(string $hhVacancyId, bool $hardPassed, ?string $hardReason, ?bool $aiMatch): string
    {
        $vacancy = VacancyFactory::create($hhVacancyId);
        $this->vacancies->insertIfNew($vacancy);
        $this->evaluations->insertIfNew(new VacancyEvaluation(
            Uuid::v7()->toRfc4122(),
            $vacancy->id,
            $this->userId,
            $hardPassed,
            $hardReason,
            $aiMatch,
            $aiMatch === null ? null : 60,
            $aiMatch === null ? null : 'причина модели',
        ));

        return $vacancy->id;
    }
}
