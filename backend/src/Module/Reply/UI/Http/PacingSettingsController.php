<?php

declare(strict_types=1);

namespace App\Module\Reply\UI\Http;

use App\Module\Reply\Application\GetPacingSettingsQuery;
use App\Module\Reply\Application\GetPacingSettingsQueryHandler;
use App\Module\Reply\Application\UpdatePacingSettingsCommand;
use App\Module\Reply\Application\UpdatePacingSettingsHandler;
use App\Module\Reply\Domain\PacingSettings;
use App\Shared\Domain\OwnerProviderInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Настройки распределения откликов во времени: промежутки между откликами и ночная пауза.
 */
final class PacingSettingsController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param GetPacingSettingsQueryHandler $getHandler Чтение настроек
     * @param UpdatePacingSettingsHandler $updateHandler Сохранение настроек
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly GetPacingSettingsQueryHandler $getHandler,
        private readonly UpdatePacingSettingsHandler $updateHandler,
    ) {
    }

    /**
     * GET /settings/pacing — настройки распределения.
     *
     * @return JsonResponse (minGapSeconds, maxGapSeconds, nightPauseEnabled)
     */
    #[Route('/api/v1/settings/pacing', name: 'api_settings_pacing_get', methods: ['GET'])]
    public function get(): JsonResponse
    {
        return new JsonResponse($this->toArray($this->getHandler->getSettings(new GetPacingSettingsQuery($this->owner->ownerId()))));
    }

    /**
     * PUT /settings/pacing — сохраняет настройки распределения.
     *
     * @param PacingSettingsPayload $payload Новые настройки
     * @return JsonResponse Сохранённые настройки
     */
    #[Route('/api/v1/settings/pacing', name: 'api_settings_pacing_update', methods: ['PUT'])]
    public function update(#[MapRequestPayload] PacingSettingsPayload $payload): JsonResponse
    {
        $saved = $this->updateHandler->updateSettings(new UpdatePacingSettingsCommand(
            $this->owner->ownerId(),
            new PacingSettings($payload->minGapSeconds, $payload->maxGapSeconds, $payload->nightPauseEnabled),
        ));

        return new JsonResponse($this->toArray($saved));
    }

    /**
     * Превращает настройки в массив ответа.
     *
     * @param PacingSettings $settings Настройки распределения
     * @return array<string, mixed> Поля ответа
     */
    private function toArray(PacingSettings $settings): array
    {
        return [
            'minGapSeconds' => $settings->minGapSeconds,
            'maxGapSeconds' => $settings->maxGapSeconds,
            'nightPauseEnabled' => $settings->nightPauseEnabled,
        ];
    }
}
