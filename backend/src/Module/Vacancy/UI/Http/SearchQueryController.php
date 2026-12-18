<?php

declare(strict_types=1);

namespace App\Module\Vacancy\UI\Http;

use App\Module\Vacancy\Application\AddSearchQueryCommand;
use App\Module\Vacancy\Application\AddSearchQueryHandler;
use App\Module\Vacancy\Application\SearchQueryLimitReachedException;
use App\Module\Vacancy\Domain\SearchQuery;
use App\Module\Vacancy\Domain\SearchQueryRepositoryInterface;
use App\Shared\Domain\OwnerProviderInterface;
use App\Shared\UI\Http\ApiErrorResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Поисковые фразы владельца (TZ 10): список, добавление, удаление. Читать и удалять достаточно хранилища напрямую,
 * добавление идёт через обработчик, потому что у него есть правила (единый вид текста, предел числа фраз).
 */
final class SearchQueryController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param AddSearchQueryHandler $addHandler Добавление фразы
     * @param SearchQueryRepositoryInterface $searchQueries Хранилище фраз
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly AddSearchQueryHandler $addHandler,
        private readonly SearchQueryRepositoryInterface $searchQueries,
    ) {
    }

    /**
     * Включённые фразы.
     *
     * @return JsonResponse Ответ со списком items: id, queryText
     */
    #[Route('/api/v1/search-queries', name: 'api_search_queries_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse(['items' => array_map($this->toArray(...), $this->searchQueries->findActive())]);
    }

    /**
     * Добавляет фразу (повторное добавление той же фразы безопасно).
     *
     * @param AddSearchQueryPayload $payload Текст фразы
     * @return JsonResponse Фраза, 201; при предельном числе фраз — 409
     */
    #[Route('/api/v1/search-queries', name: 'api_search_queries_add', methods: ['POST'])]
    public function add(#[MapRequestPayload] AddSearchQueryPayload $payload): JsonResponse
    {
        try {
            $searchQuery = $this->addHandler->addSearchQuery(new AddSearchQueryCommand($this->owner->ownerId(), $payload->queryText));
        } catch (SearchQueryLimitReachedException $limitReached) {
            return ApiErrorResponse::create(409, 'search_query_limit', $limitReached->getMessage());
        }

        return new JsonResponse($this->toArray($searchQuery), 201);
    }

    /**
     * Удаляет фразу.
     *
     * @param string $id UUID фразы
     * @return JsonResponse Статус deleted либо 404
     */
    #[Route('/api/v1/search-queries/{id}', name: 'api_search_queries_delete', methods: ['DELETE'], requirements: ['id' => Requirement::UUID])]
    public function delete(string $id): JsonResponse
    {
        if (!$this->searchQueries->delete($this->owner->ownerId(), $id)) {
            return ApiErrorResponse::create(404, 'not_found', 'Поисковая фраза не найдена');
        }

        return new JsonResponse(['status' => 'deleted']);
    }

    /**
     * Описание фразы в ответе.
     *
     * @param SearchQuery $searchQuery Фраза
     * @return array{id: string, queryText: string} Поля ответа
     */
    private function toArray(SearchQuery $searchQuery): array
    {
        return ['id' => $searchQuery->id, 'queryText' => $searchQuery->queryText];
    }
}
