<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Vacancy;

use App\Module\Vacancy\Domain\SalaryRange;
use App\Module\Vacancy\Infrastructure\DoctrineVacancyRepository;
use OutOfBoundsException;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\VacancyFactory;

/**
 * Интеграционные тесты хранилища вакансий против настоящего PostgreSQL.
 *
 * Главное: идемпотентность вставки обеспечивает уникальный ключ БД
 * (INSERT ... ON CONFLICT DO NOTHING), а не предварительная проверка (TZ 5.3).
 */
final class DoctrineVacancyRepositoryTest extends IntegrationTestCase
{
    private DoctrineVacancyRepository $vacancies;

    /**
     * Создаёт репозиторий поверх настоящего подключения.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->vacancies = new DoctrineVacancyRepository($this->connection);
    }

    /**
     * Новая вакансия вставляется, повтор с тем же номером на hh.ru — нет, и строка остаётся одна.
     *
     * @return void
     */
    public function testSecondInsertOfSameHhVacancyIsIgnored(): void
    {
        $hhVacancyId = 'it-' . bin2hex(random_bytes(4));

        $firstInserted = $this->vacancies->insertIfNew(VacancyFactory::create($hhVacancyId));
        $secondInserted = $this->vacancies->insertIfNew(VacancyFactory::create($hhVacancyId));

        self::assertTrue($firstInserted);
        self::assertFalse($secondInserted);
        self::assertSame(
            1,
            $this->fetchInteger("SELECT COUNT(*) FROM vacancies WHERE hh_vacancy_id = '" . $hhVacancyId . "'"),
        );
    }

    /**
     * Вакансия читается обратно целиком; неуказанная зарплата остаётся null.
     *
     * @return void
     */
    public function testRoundTripKeepsFieldsAndNullSalary(): void
    {
        $withoutSalary = VacancyFactory::create('it-' . bin2hex(random_bytes(4)), salary: new SalaryRange(null, null, null), city: null);
        $this->vacancies->insertIfNew($withoutSalary);

        $stored = $this->vacancies->getById($withoutSalary->id);

        self::assertSame($withoutSalary->hhVacancyId, $stored->hhVacancyId);
        self::assertSame($withoutSalary->title, $stored->title);
        self::assertSame($withoutSalary->description, $stored->description);
        self::assertTrue($stored->salary->isUnspecified());
        self::assertNull($stored->city);
        self::assertSame($withoutSalary->url, $stored->url);
        self::assertSame(
            $withoutSalary->publishedAt->getTimestamp(),
            $stored->publishedAt->getTimestamp(),
        );
    }

    /**
     * Фильтр неизвестных номеров оставляет только те, которых нет в базе.
     *
     * @return void
     */
    public function testFilterUnknownKeepsOnlyNewIds(): void
    {
        $knownId = 'it-' . bin2hex(random_bytes(4));
        $newId = 'it-' . bin2hex(random_bytes(4));
        $this->vacancies->insertIfNew(VacancyFactory::create($knownId));

        self::assertSame([$newId], $this->vacancies->filterUnknownHhIds([$knownId, $newId]));
        self::assertSame([], $this->vacancies->filterUnknownHhIds([]));
    }

    /**
     * Отсутствующая вакансия — исключение, а не null.
     *
     * @return void
     */
    public function testGetByIdOfMissingVacancyThrows(): void
    {
        $this->expectException(OutOfBoundsException::class);

        $this->vacancies->getById('018f0000-0000-7000-8000-000000000000');
    }
}
