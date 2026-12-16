<?php

declare(strict_types=1);

namespace App\Module\Vacancy\UI\Http;

use App\Module\Vacancy\Application\GetVacancyQuery;
use App\Module\Vacancy\Application\GetVacancyQueryHandler;
use App\Module\Vacancy\Application\ListVacanciesQuery;
use App\Module\Vacancy\Application\ListVacanciesQueryHandler;
use App\Module\Vacancy\Application\UpdateCodeWordCommand;
use App\Module\Vacancy\Application\UpdateCodeWordHandler;
use App\Module\Vacancy\Application\VacancySummary;
use App\Shared\Domain\OwnerProviderInterface;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Вакансии (TZ 10, «Вакансии»): список с фильтром, карточка с оценкой, правка кодового слова.
 */
final class VacancyController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param ListVacanciesQueryHandler $listHandler Список
     * @param GetVacancyQueryHandler $getHandler Карточка
     * @param UpdateCodeWordHandler $codeWordHandler Правка кодового слова
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly ListVacanciesQueryHandler $listHandler,
        private readonly GetVacancyQueryHandler $getHandler,
        private readonly UpdateCodeWordHandler $codeWordHandler,
    ) {
    }

    /**
     * GET /vacancies?filter=all|passed|rejected&page=1&perPage=20 — список вакансий.
     *
     * @param VacancyListParams $params Фильтр и страница
     * @return JsonResponse {items, page, perPage, total, totalPages}
     */
    #[Route('/api/v1/vacancies', name: 'api_vacancies_list', methods: ['GET'])]
    public function list(#[MapQueryString] VacancyListParams $params = new VacancyListParams()): JsonResponse
    {
        $result = $this->listHandler->listVacancies(new ListVacanciesQuery($this->owner->ownerId(), $params->filter, $params->page, $params->perPage));

        return new JsonResponse([
            'items' => array_map($this->summaryToArray(...), $result->items),
            'page' => $result->page,
            'perPage' => $result->perPage,
            'total' => $result->total,
            'totalPages' => $result->totalPages,
        ]);
    }

    /**
     * GET /vacancies/{id} — вакансия целиком вместе с оценкой.
     *
     * @param string $id UUID вакансии
     * @return JsonResponse Вакансия с описанием и оценкой
     */
    #[Route('/api/v1/vacancies/{id}', name: 'api_vacancies_get', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function get(string $id): JsonResponse
    {
        $details = $this->getHandler->getVacancy(new GetVacancyQuery($this->owner->ownerId(), $id));

        return new JsonResponse($this->summaryToArray($details->summary) + [
            'description' => $details->description,
            'workFormat' => $details->workFormat,
            'employment' => $details->employment,
        ]);
    }

    /**
     * PUT /vacancies/{id}/code-word — поправить кодовое слово вручную.
     *
     * @param string $id UUID вакансии
     * @param CodeWordPayload $payload Новое слово
     * @return JsonResponse {codeWord}
     */
    #[Route('/api/v1/vacancies/{id}/code-word', name: 'api_vacancies_code_word', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    public function updateCodeWord(string $id, #[MapRequestPayload] CodeWordPayload $payload): JsonResponse
    {
        $result = $this->codeWordHandler->updateCodeWord(new UpdateCodeWordCommand($id, $payload->codeWord));

        return new JsonResponse(['codeWord' => $result->codeWord]);
    }

    /**
     * Превращает краткое описание вакансии в массив ответа (camelCase).
     *
     * @param VacancySummary $summary Вакансия
     * @return array<string, mixed> Поля ответа
     */
    private function summaryToArray(VacancySummary $summary): array
    {
        return [
            'id' => $summary->id,
            'hhVacancyId' => $summary->hhVacancyId,
            'title' => $summary->title,
            'companyName' => $summary->companyName,
            'salaryFrom' => $summary->salaryFrom,
            'salaryTo' => $summary->salaryTo,
            'currency' => $summary->currency,
            'city' => $summary->city,
            'url' => $summary->url,
            'codeWord' => $summary->codeWord,
            'publishedAt' => $summary->publishedAt->format(DateTimeInterface::ATOM),
            'evaluation' => [
                'state' => $summary->evaluationState->value,
                'reason' => $summary->evaluationReason,
                'aiScore' => $summary->aiScore,
            ],
        ];
    }
}
