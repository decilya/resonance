<?php

declare(strict_types=1);

namespace App\Module\Letter\UI\Http;

use App\Module\Letter\Application\SyncResumesHandler;
use App\Module\Letter\Application\SyncResumesStatus;
use App\Module\Letter\Domain\Resume;
use App\Module\Letter\Domain\ResumeRepositoryInterface;
use App\Shared\Domain\OwnerProviderInterface;
use App\Shared\UI\Http\ApiErrorResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Резюме владельца (TZ 10): список, синхронизация с hh.ru, правка названия, текста и участия в откликах.
 */
final class ResumeController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param ResumeRepositoryInterface $resumes Хранилище резюме
     * @param SyncResumesHandler $syncHandler Синхронизация с hh.ru
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly ResumeRepositoryInterface $resumes,
        private readonly SyncResumesHandler $syncHandler,
    ) {
    }

    /**
     * Резюме владельца.
     *
     * @return JsonResponse Ответ со списком items: id, hhResumeId, title, text, isActive
     */
    #[Route('/api/v1/resumes', name: 'api_resumes_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse(['items' => array_map($this->toArray(...), $this->resumes->findAll($this->owner->ownerId()))]);
    }

    /**
     * Подтягивает резюме с hh.ru.
     *
     * @return JsonResponse Ответ со статусом synced и числом резюме либо ошибка: не подключено, вход устарел, капча, недоступно
     */
    #[Route('/api/v1/resumes/sync', name: 'api_resumes_sync', methods: ['POST'])]
    public function sync(): JsonResponse
    {
        $syncResult = $this->syncHandler->syncResumes($this->owner->ownerId());

        return match ($syncResult->status) {
            SyncResumesStatus::Synced => new JsonResponse(['status' => 'synced', 'count' => $syncResult->syncedCount]),
            SyncResumesStatus::NotConnected => ApiErrorResponse::create(409, 'hh_not_connected', 'hh.ru не подключён: сначала подключитесь'),
            SyncResumesStatus::AuthExpired => ApiErrorResponse::create(409, 'auth_expired', 'Данные входа в hh.ru устарели: подключитесь заново'),
            SyncResumesStatus::Captcha => ApiErrorResponse::create(409, 'captcha_required', 'hh.ru показал проверку на робота: попробуйте позже'),
            SyncResumesStatus::Unavailable => ApiErrorResponse::create(503, 'hh_unavailable', 'Не удалось связаться с hh.ru, попробуйте позже'),
        };
    }

    /**
     * Меняет резюме.
     *
     * @param string $id UUID резюме
     * @param UpdateResumePayload $payload Название, текст и участие в откликах
     * @return JsonResponse Изменённые поля резюме либо 404
     */
    #[Route('/api/v1/resumes/{id}', name: 'api_resumes_update', methods: ['PUT'], requirements: ['id' => Requirement::UUID])]
    public function update(string $id, #[MapRequestPayload] UpdateResumePayload $payload): JsonResponse
    {
        if (!$this->resumes->update($this->owner->ownerId(), $id, $payload->title, $payload->text, $payload->isActive)) {
            return ApiErrorResponse::create(404, 'not_found', 'Резюме не найдено');
        }

        return new JsonResponse(['id' => $id, 'title' => $payload->title, 'text' => $payload->text, 'isActive' => $payload->isActive]);
    }

    /**
     * Описание резюме в ответе.
     *
     * @param Resume $resume Резюме
     * @return array{id: string, hhResumeId: string|null, title: string, text: string, isActive: bool} Поля ответа
     */
    private function toArray(Resume $resume): array
    {
        return ['id' => $resume->id, 'hhResumeId' => $resume->hhResumeId, 'title' => $resume->title, 'text' => $resume->text, 'isActive' => $resume->isActive];
    }
}
