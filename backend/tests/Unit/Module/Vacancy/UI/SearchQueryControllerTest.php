<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy\UI;

use App\Module\Vacancy\Application\AddSearchQueryHandler;
use App\Module\Vacancy\Domain\SearchQuery;
use App\Module\Vacancy\UI\Http\AddSearchQueryPayload;
use App\Module\Vacancy\UI\Http\SearchQueryController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Validator\Validation;
use Tests\Support\FixedOwner;
use Tests\Support\InMemorySearchQueryRepository;

/**
 * Тесты API поисковых фраз: список, добавление (включая предел), удаление и проверка тела запроса.
 */
final class SearchQueryControllerTest extends TestCase
{
    /**
     * Добавленная фраза появляется в списке; ответ на добавление — 201 с номером и текстом.
     *
     * @return void
     */
    public function testAddedQueryAppearsInList(): void
    {
        $controller = $this->controller(new InMemorySearchQueryRepository());

        $created = $controller->add(new AddSearchQueryPayload('  php   symfony '));
        $listed = $controller->list();

        self::assertSame(201, $created->getStatusCode());
        self::assertSame('php symfony', $this->decode($created)['queryText']);
        self::assertSame([$this->decode($created)], $this->decode($listed)['items']);
    }

    /**
     * Предельное число фраз: 409 с кодом search_query_limit.
     *
     * @return void
     */
    public function testLimitIsReportedAsConflict(): void
    {
        $controller = $this->controller(new InMemorySearchQueryRepository());
        for ($index = 1; $index <= AddSearchQueryHandler::MAX_ACTIVE_QUERIES; ++$index) {
            $controller->add(new AddSearchQueryPayload('фраза ' . $index));
        }

        $overLimit = $controller->add(new AddSearchQueryPayload('лишняя'));

        self::assertSame(409, $overLimit->getStatusCode());
        self::assertSame('search_query_limit', $this->errorCode($overLimit));
    }

    /**
     * Удаление: существующая фраза удаляется, повторное удаление и чужой номер — 404.
     *
     * @return void
     */
    public function testDeleteRemovesQueryOnce(): void
    {
        $controller = $this->controller(new InMemorySearchQueryRepository([new SearchQuery('q-existing', 'php')]));

        $first = $controller->delete('q-existing');
        $second = $controller->delete('q-existing');

        self::assertSame(['status' => 'deleted'], $this->decode($first));
        self::assertSame(404, $second->getStatusCode());
        self::assertSame('not_found', $this->errorCode($second));
        self::assertSame([], $this->decode($controller->list())['items']);
    }

    /**
     * Пустая фраза и слишком длинная не проходят проверку тела.
     *
     * @return void
     */
    public function testPayloadValidation(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(0, $validator->validate(new AddSearchQueryPayload('php')));
        self::assertGreaterThan(0, count($validator->validate(new AddSearchQueryPayload(''))));
        self::assertGreaterThan(0, count($validator->validate(new AddSearchQueryPayload(str_repeat('я', 256)))));
    }

    /**
     * Собирает контроллер над хранилищем в памяти.
     *
     * @param InMemorySearchQueryRepository $repository Хранилище
     * @return SearchQueryController Контроллер владельца «owner-1»
     */
    private function controller(InMemorySearchQueryRepository $repository): SearchQueryController
    {
        return new SearchQueryController(new FixedOwner(), new AddSearchQueryHandler($repository), $repository);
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

    /**
     * Код ошибки из ответа единой формы.
     *
     * @param JsonResponse $response Ответ с ошибкой
     * @return string Код ошибки
     */
    private function errorCode(JsonResponse $response): string
    {
        $error = $this->decode($response)['error'] ?? null;
        self::assertIsArray($error);
        self::assertIsString($error['code'] ?? null);

        return $error['code'];
    }
}
