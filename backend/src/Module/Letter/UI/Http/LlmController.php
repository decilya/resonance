<?php

declare(strict_types=1);

namespace App\Module\Letter\UI\Http;

use App\Module\Letter\Application\ListLlmProvidersQueryHandler;
use App\Module\Letter\Application\LlmProviderStatus;
use App\Module\Letter\Application\LlmSpendLimitReachedException;
use App\Module\Letter\Application\LlmUnavailableException;
use App\Module\Letter\Application\NoActiveResumeException;
use App\Module\Letter\Application\TestLetterHandler;
use App\Shared\Domain\OwnerProviderInterface;
use App\Shared\UI\Http\ApiErrorResponse;
use App\Shared\UI\Http\VacancyIdPayload;
use OutOfBoundsException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Языковые модели (TZ 10): состояние источников и пробное письмо без создания отклика.
 */
final class LlmController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param ListLlmProvidersQueryHandler $providersHandler Состояние источников
     * @param TestLetterHandler $testLetterHandler Пробное письмо
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly ListLlmProvidersQueryHandler $providersHandler,
        private readonly TestLetterHandler $testLetterHandler,
    ) {
    }

    /**
     * Источники моделей и состояние их предохранителей.
     *
     * @return JsonResponse Список items: name, isPaid, circuitOpen
     */
    #[Route('/api/v1/llm/providers', name: 'api_llm_providers', methods: ['GET'])]
    public function providers(): JsonResponse
    {
        return new JsonResponse(['items' => array_map(
            static fn (LlmProviderStatus $provider): array => ['name' => $provider->name, 'isPaid' => $provider->isPaid, 'circuitOpen' => $provider->circuitOpen],
            $this->providersHandler->listProviders(),
        )]);
    }

    /**
     * Пробное письмо для вакансии.
     *
     * @param VacancyIdPayload $payload Вакансия
     * @return JsonResponse Письмо, источник, токены и замечания проверки либо ошибка
     */
    #[Route('/api/v1/llm/test-letter', name: 'api_llm_test_letter', methods: ['POST'])]
    public function testLetter(#[MapRequestPayload] VacancyIdPayload $payload): JsonResponse
    {
        try {
            $letter = $this->testLetterHandler->testLetter($this->owner->ownerId(), $payload->vacancyId);
        } catch (OutOfBoundsException) {
            return ApiErrorResponse::create(404, 'not_found', 'Вакансия не найдена');
        } catch (NoActiveResumeException) {
            return ApiErrorResponse::create(409, 'no_active_resume', 'Нет активного резюме: добавьте резюме и включите его');
        } catch (LlmSpendLimitReachedException) {
            return ApiErrorResponse::create(503, 'llm_spend_limit', 'Локальная модель недоступна, а месячный предел расходов на платные модели исчерпан');
        } catch (LlmUnavailableException) {
            return ApiErrorResponse::create(503, 'llm_unavailable', 'Модели недоступны, попробуйте позже');
        }

        return new JsonResponse([
            'letterText' => $letter->letterText,
            'provider' => $letter->providerName,
            'tokensUsed' => $letter->tokensUsed,
            'violations' => $letter->violations,
            'valid' => $letter->violations === [],
        ]);
    }
}
