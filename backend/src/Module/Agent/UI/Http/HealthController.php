<?php

declare(strict_types=1);

namespace App\Module\Agent\UI\Http;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Проверка живости серверной части. Используется make health и наблюдением.
 */
final class HealthController
{
    /**
     * GET /health — проверка живости серверной части; токена не требует.
     *
     * @return JsonResponse (status, service)
     */
    #[Route('/api/v1/health', name: 'api_health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok', 'service' => 'resonance-backend']);
    }
}
