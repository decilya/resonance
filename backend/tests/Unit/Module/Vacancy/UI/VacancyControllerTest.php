<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy\UI;

use App\Module\Vacancy\Application\GetVacancyQueryHandler;
use App\Module\Vacancy\Application\ListVacanciesQueryHandler;
use App\Module\Vacancy\Application\UpdateCodeWordHandler;
use App\Module\Vacancy\Application\VacancyDetails;
use App\Module\Vacancy\Application\VacancyEvaluationState;
use App\Module\Vacancy\Application\VacancyListFilter;
use App\Module\Vacancy\Application\VacancyPage;
use App\Module\Vacancy\Application\VacancyReadModelInterface;
use App\Module\Vacancy\Application\VacancySummary;
use App\Module\Vacancy\UI\Http\CodeWordPayload;
use App\Module\Vacancy\UI\Http\VacancyController;
use App\Module\Vacancy\UI\Http\VacancyListParams;
use App\Shared\Domain\OwnerProviderInterface;
use DateTimeImmutable;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Validator\Validation;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\InMemoryVacancyRepository;

/**
 * Тесты контроллера вакансий: форма ответов, проверка параметров и правка кодового слова (TZ 10).
 */
final class VacancyControllerTest extends TestCase
{
    private InMemoryVacancyRepository $vacancies;

    private VacancyController $controller;

    /**
     * Собирает контроллер с настоящими обработчиками и заготовкой чтения.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->vacancies = new InMemoryVacancyRepository();
        $summary = new VacancySummary(
            '018f0000-0000-7000-8000-000000000001',
            '777',
            'PHP-разработчик',
            'ООО Ромашка',
            150000,
            null,
            'RUB',
            'Москва',
            'https://hh.ru/vacancy/777',
            'Радуга',
            new DateTimeImmutable('2026-12-16T09:00:00+00:00'),
            VacancyEvaluationState::Rejected,
            'stop_word: Стоп-слово «стартап»',
            null,
        );
        $readModel = new class ($summary) implements VacancyReadModelInterface {
            /**
             * @param VacancySummary $summary Единственная вакансия заготовки
             */
            public function __construct(private readonly VacancySummary $summary)
            {
            }

            /**
             * Отдаёт страницу с одной вакансией и общим числом 45.
             *
             * @param string $userId Владелец
             * @param VacancyListFilter $filter Фильтр
             * @param int $page Страница
             * @param int $perPage Размер страницы
             * @return VacancyPage Страница
             */
            #[\Override]
            public function list(string $userId, VacancyListFilter $filter, int $page, int $perPage): VacancyPage
            {
                return new VacancyPage([$this->summary], 45);
            }

            /**
             * Отдаёт вакансию либо исключение «не найдено».
             *
             * @param string $userId Владелец
             * @param string $vacancyId Вакансия
             * @return VacancyDetails Карточка
             */
            #[\Override]
            public function get(string $userId, string $vacancyId): VacancyDetails
            {
                return $vacancyId === $this->summary->id
                    ? new VacancyDetails($this->summary, 'Полное описание', 'remote', 'full')
                    : throw new OutOfBoundsException('нет такой');
            }
        };

        $owner = new class implements OwnerProviderInterface {
            /**
             * Номер владельца.
             *
             * @return string Номер
             */
            #[\Override]
            public function ownerId(): string
            {
                return 'owner-1';
            }
        };
        $this->controller = new VacancyController(
            $owner,
            new ListVacanciesQueryHandler($readModel),
            new GetVacancyQueryHandler($readModel),
            new UpdateCodeWordHandler($this->vacancies),
        );
    }

    /**
     * Список: фильтр и страница доходят до чтения, в ответе — постраничные данные и оценка в camelCase.
     *
     * @return void
     */
    public function testListShapeAndPagination(): void
    {
        $response = $this->controller->list(new VacancyListParams(VacancyListFilter::Rejected, 2, 20));

        $body = $this->decode($response);
        self::assertSame(2, $body['page']);
        self::assertSame(45, $body['total']);
        self::assertSame(3, $body['totalPages']);
        self::assertEquals([[
            'id' => '018f0000-0000-7000-8000-000000000001',
            'hhVacancyId' => '777',
            'title' => 'PHP-разработчик',
            'companyName' => 'ООО Ромашка',
            'salaryFrom' => 150000,
            'salaryTo' => null,
            'currency' => 'RUB',
            'city' => 'Москва',
            'url' => 'https://hh.ru/vacancy/777',
            'codeWord' => 'Радуга',
            'publishedAt' => '2026-12-16T09:00:00+00:00',
            'evaluation' => ['state' => 'rejected', 'reason' => 'stop_word: Стоп-слово «стартап»', 'aiScore' => null],
        ]], $body['items']);
    }

    /**
     * Карточка добавляет описание, формат работы и занятость.
     *
     * @return void
     */
    public function testGetAddsDescription(): void
    {
        $body = $this->decode($this->controller->get('018f0000-0000-7000-8000-000000000001'));

        self::assertSame('Полное описание', $body['description']);
        self::assertSame('remote', $body['workFormat']);
        self::assertSame('Радуга', $body['codeWord']);
    }

    /**
     * Отсутствующая вакансия — исключение «не найдено» (слушатель превратит его в 404).
     *
     * @return void
     */
    public function testGetMissingVacancyThrows(): void
    {
        $this->expectException(OutOfBoundsException::class);

        $this->controller->get('018f0000-0000-7000-8000-0000000000ff');
    }

    /**
     * Правка кодового слова: слово обрезается, пустое превращается в «нет слова».
     *
     * @return void
     */
    public function testUpdateCodeWordTrimsAndClears(): void
    {
        $vacancy = VacancyFactory::create('777');
        $this->vacancies->insertIfNew($vacancy);

        $changed = $this->decode($this->controller->updateCodeWord($vacancy->id, new CodeWordPayload('  Маяк  ')));
        self::assertSame(['codeWord' => 'Маяк'], $changed);
        self::assertSame('Маяк', $this->vacancies->getById($vacancy->id)->codeWord);

        $cleared = $this->decode($this->controller->updateCodeWord($vacancy->id, new CodeWordPayload('   ')));
        self::assertSame(['codeWord' => null], $cleared);
        self::assertNull($this->vacancies->getById($vacancy->id)->codeWord);
    }

    /**
     * Правила проверки параметров: страница положительная, размер страницы 1–100, слово до 100 знаков.
     *
     * @return void
     */
    public function testParameterValidation(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(0, $validator->validate(new VacancyListParams()));
        self::assertGreaterThan(0, count($validator->validate(new VacancyListParams(page: 0))));
        self::assertGreaterThan(0, count($validator->validate(new VacancyListParams(perPage: 101))));
        self::assertCount(0, $validator->validate(new CodeWordPayload(null)));
        self::assertGreaterThan(0, count($validator->validate(new CodeWordPayload(str_repeat('я', 101)))));
    }

    /**
     * Разбирает JSON-ответ.
     *
     * @param JsonResponse $response Ответ
     * @return array<string, mixed> Тело ответа
     */
    private function decode(JsonResponse $response): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }
}
