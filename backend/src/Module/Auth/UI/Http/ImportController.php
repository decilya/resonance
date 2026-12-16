<?php

declare(strict_types=1);

namespace App\Module\Auth\UI\Http;

use App\Module\Auth\Application\ImportHhSessionCommand;
use App\Module\Auth\Application\ImportHhSessionHandler;
use App\Module\Auth\Application\ImportHhSessionStatus;
use App\Shared\Domain\OwnerProviderInterface;
use App\Shared\UI\Http\ApiErrorResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Запасное подключение hh.ru вставкой данных браузера (TZ 8.2, POST /hh/connect/import).
 */
final class ImportController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param ImportHhSessionHandler $importHandler Обработчик импорта
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly ImportHhSessionHandler $importHandler,
    ) {
    }

    /**
     * Подключает hh.ru вставленными данными браузера.
     *
     * @param ImportPayload $payload Вставленный JSON состояния браузера
     * @return JsonResponse (status: "connected") либо ошибка формы данных или отказ hh.ru
     */
    #[Route('/api/v1/hh/connect/import', name: 'api_hh_connect_import', methods: ['POST'])]
    public function __invoke(#[MapRequestPayload] ImportPayload $payload): JsonResponse
    {
        $importOutcome = $this->importHandler->importSession(new ImportHhSessionCommand($this->owner->ownerId(), $payload->storageStateJson, $payload->acceptRisk));

        return match ($importOutcome->status) {
            ImportHhSessionStatus::ConsentRequired => ApiErrorResponse::create(422, 'consent_required', 'Нужно согласие: соглашение hh.ru запрещает массовые отклики, риск блокировки аккаунта на вас'),
            ImportHhSessionStatus::Connected => new JsonResponse(['status' => 'connected']),
            ImportHhSessionStatus::InvalidFormat => ApiErrorResponse::create(422, 'invalid_storage_state', 'Данные браузера неверной формы: нужен JSON с cookies hh.ru'),
            ImportHhSessionStatus::SessionRejected => ApiErrorResponse::create(422, 'session_rejected', 'hh.ru не признал вставленные данные входа'),
            ImportHhSessionStatus::Unavailable => ApiErrorResponse::create(503, 'hh_unavailable', 'Не удалось проверить вход на hh.ru, попробуйте позже'),
        };
    }
}
