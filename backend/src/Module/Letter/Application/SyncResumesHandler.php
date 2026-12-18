<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use App\Module\Letter\Domain\ResumeRepositoryInterface;
use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\HhSessionUnavailableException;

/**
 * Подтягивает резюме владельца с hh.ru под его данными входа и сохраняет их (POST /resumes/sync).
 */
final class SyncResumesHandler
{
    /**
     * @param HhSessionStateProviderInterface $sessionState Данные входа владельца (модуль Auth)
     * @param HhResumesGatewayInterface $hh Получение резюме с hh.ru
     * @param ResumeRepositoryInterface $resumes Хранилище резюме
     */
    public function __construct(
        private readonly HhSessionStateProviderInterface $sessionState,
        private readonly HhResumesGatewayInterface $hh,
        private readonly ResumeRepositoryInterface $resumes,
    ) {
    }

    /**
     * Синхронизирует резюме.
     *
     * @param string $userId UUID владельца
     * @return SyncResumesResult Обновлены, не подключено, вход устарел, капча или недоступно
     */
    public function syncResumes(string $userId): SyncResumesResult
    {
        try {
            $storageState = $this->sessionState->storageStateFor($userId);
        } catch (HhSessionUnavailableException) {
            return new SyncResumesResult(SyncResumesStatus::NotConnected);
        }

        $fetched = $this->hh->fetchResumes($storageState);
        if ($fetched->status !== HhResumesFetchStatus::Ok) {
            return new SyncResumesResult(match ($fetched->status) {
                HhResumesFetchStatus::AuthExpired => SyncResumesStatus::AuthExpired,
                HhResumesFetchStatus::Captcha => SyncResumesStatus::Captcha,
                default => SyncResumesStatus::Unavailable,
            });
        }

        $this->resumes->saveSynced($userId, $fetched->resumes);

        return new SyncResumesResult(SyncResumesStatus::Synced, count($fetched->resumes));
    }
}
