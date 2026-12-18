<?php

declare(strict_types=1);

namespace App\Module\Filter\UI\Http;

use App\Module\Filter\Application\AiFilterResponseInvalidException;
use App\Module\Filter\Application\AiFilterUnavailableException;
use App\Module\Filter\Application\TestAiFilterHandler;
use App\Shared\Domain\OwnerProviderInterface;
use App\Shared\UI\Http\ApiErrorResponse;
use App\Shared\UI\Http\VacancyIdPayload;
use OutOfBoundsException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Пробная оценка вакансии моделью с текущим текстом правил (POST /llm/test-filter): ничего не сохраняет.
 */
final class AiFilterTestController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param TestAiFilterHandler $handler Пробная оценка
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly TestAiFilterHandler $handler,
    ) {
    }

    /**
     * Оценивает вакансию моделью.
     *
     * @param VacancyIdPayload $payload Вакансия
     * @return JsonResponse Подходит ли, оценка и причина либо ошибка
     */
    #[Route('/api/v1/llm/test-filter', name: 'api_llm_test_filter', methods: ['POST'])]
    public function testFilter(#[MapRequestPayload] VacancyIdPayload $payload): JsonResponse
    {
        try {
            $decision = $this->handler->testAiFilter($this->owner->ownerId(), $payload->vacancyId);
        } catch (OutOfBoundsException) {
            return ApiErrorResponse::create(404, 'not_found', 'Вакансия не найдена');
        } catch (AiFilterUnavailableException) {
            return ApiErrorResponse::create(503, 'llm_unavailable', 'Модель недоступна, попробуйте позже');
        } catch (AiFilterResponseInvalidException) {
            return ApiErrorResponse::create(502, 'llm_invalid_response', 'Модель ответила в неверной форме');
        }

        return new JsonResponse(['match' => $decision->match, 'score' => $decision->score, 'reason' => $decision->reason]);
    }
}
