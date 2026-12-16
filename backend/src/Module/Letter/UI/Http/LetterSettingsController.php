<?php

declare(strict_types=1);

namespace App\Module\Letter\UI\Http;

use App\Module\Letter\Application\GetLetterSettingsQuery;
use App\Module\Letter\Application\GetLetterSettingsQueryHandler;
use App\Module\Letter\Application\UpdateLetterSettingsCommand;
use App\Module\Letter\Application\UpdateLetterSettingsHandler;
use App\Module\Letter\Domain\LetterPrompt;
use App\Module\Letter\Domain\LetterSettings;
use App\Shared\Domain\OwnerProviderInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Настройки писем (страница /settings/letter): основное задание, указания, тон, контакты, модель.
 * Вместе с настройками отдаётся заводской текст задания для кнопки «вернуть заводской».
 */
final class LetterSettingsController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param GetLetterSettingsQueryHandler $getHandler Чтение настроек
     * @param UpdateLetterSettingsHandler $updateHandler Сохранение настроек
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly GetLetterSettingsQueryHandler $getHandler,
        private readonly UpdateLetterSettingsHandler $updateHandler,
    ) {
    }

    /**
     * GET /settings/letter — настройки писем.
     *
     * @return JsonResponse Настройки в camelCase и заводской текст задания
     */
    #[Route('/api/v1/settings/letter', name: 'api_settings_letter_get', methods: ['GET'])]
    public function get(): JsonResponse
    {
        return new JsonResponse($this->toArray($this->getHandler->getSettings(new GetLetterSettingsQuery($this->owner->ownerId()))));
    }

    /**
     * PUT /settings/letter — сохраняет настройки писем.
     *
     * @param UpdateLetterSettingsPayload $payload Новые настройки
     * @return JsonResponse Сохранённые настройки
     */
    #[Route('/api/v1/settings/letter', name: 'api_settings_letter_update', methods: ['PUT'])]
    public function update(#[MapRequestPayload] UpdateLetterSettingsPayload $payload): JsonResponse
    {
        $saved = $this->updateHandler->updateSettings(new UpdateLetterSettingsCommand($this->owner->ownerId(), new LetterSettings(
            $payload->systemPrompt,
            $payload->aiInstructions,
            $payload->tone,
            $payload->contacts,
            $payload->llmModel,
        )));

        return new JsonResponse($this->toArray($saved));
    }

    /**
     * Превращает настройки в массив ответа.
     *
     * @param LetterSettings $settings Настройки писем
     * @return array<string, mixed> Поля ответа
     */
    private function toArray(LetterSettings $settings): array
    {
        return [
            'systemPrompt' => $settings->systemPrompt,
            'aiInstructions' => $settings->aiInstructions,
            'tone' => $settings->tone->value,
            'contacts' => $settings->contacts,
            'llmModel' => $settings->model,
            'defaultSystemPrompt' => LetterPrompt::DEFAULT,
        ];
    }
}
