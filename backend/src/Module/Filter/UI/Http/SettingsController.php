<?php

declare(strict_types=1);

namespace App\Module\Filter\UI\Http;

use App\Module\Filter\Application\GetFilterSettingsQuery;
use App\Module\Filter\Application\GetFilterSettingsQueryHandler;
use App\Module\Filter\Application\UpdateFilterSettingsCommand;
use App\Module\Filter\Application\UpdateFilterSettingsHandler;
use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\Rules\MinimumSalaryRule;
use App\Shared\Domain\OwnerProviderInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Настройки отбора вакансий (TZ 10, «Настройки»): GET и PUT /settings.
 * Настройки писем и распределения откликов живут в своих модулях: /settings/letter и /settings/pacing.
 */
final class SettingsController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param GetFilterSettingsQueryHandler $getHandler Чтение настроек
     * @param UpdateFilterSettingsHandler $updateHandler Сохранение настроек
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly GetFilterSettingsQueryHandler $getHandler,
        private readonly UpdateFilterSettingsHandler $updateHandler,
    ) {
    }

    /**
     * GET /settings — настройки отбора.
     *
     * @return JsonResponse Настройки в camelCase
     */
    #[Route('/api/v1/settings', name: 'api_settings_get', methods: ['GET'])]
    public function get(): JsonResponse
    {
        return new JsonResponse($this->toArray($this->getHandler->getSettings(new GetFilterSettingsQuery($this->owner->ownerId()))));
    }

    /**
     * PUT /settings — сохраняет настройки отбора.
     *
     * @param UpdateSettingsPayload $payload Новые настройки
     * @return JsonResponse Сохранённые настройки
     */
    #[Route('/api/v1/settings', name: 'api_settings_update', methods: ['PUT'])]
    public function update(#[MapRequestPayload] UpdateSettingsPayload $payload): JsonResponse
    {
        $saved = $this->updateHandler->updateSettings(new UpdateFilterSettingsCommand($this->owner->ownerId(), new FilterSettings(
            $payload->minSalary,
            $payload->allowUnspecifiedSalary,
            $payload->cities,
            $payload->workFormats,
            $payload->employmentTypes,
            $payload->stopWords,
            $payload->excludedCompanies,
            $payload->aiFilterEnabled,
            $payload->aiFilterPrompt,
        )));

        return new JsonResponse($this->toArray($saved));
    }

    /**
     * Превращает настройки в массив ответа.
     *
     * @param FilterSettings $settings Настройки отбора
     * @return array<string, mixed> Поля ответа
     */
    private function toArray(FilterSettings $settings): array
    {
        return [
            'minSalary' => $settings->minSalary,
            // Порог действует только для зарплат в этой валюте; вакансии в другой по зарплате не отсеиваются.
            'minSalaryCurrency' => MinimumSalaryRule::THRESHOLD_CURRENCY,
            'allowUnspecifiedSalary' => $settings->allowUnspecifiedSalary,
            'cities' => $settings->cities,
            'workFormats' => $settings->workFormats,
            'employmentTypes' => $settings->employmentTypes,
            'stopWords' => $settings->stopWords,
            'excludedCompanies' => $settings->excludedCompanies,
            'aiFilterEnabled' => $settings->aiFilterEnabled,
            'aiFilterPrompt' => $settings->aiFilterPrompt,
        ];
    }
}
