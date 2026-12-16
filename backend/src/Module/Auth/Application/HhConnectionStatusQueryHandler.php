<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\HhSessionRepositoryInterface;

/**
 * Сообщает, подключён ли владелец к hh.ru, чем входил и когда истекает сессия.
 */
final class HhConnectionStatusQueryHandler
{
    /**
     * @param HhSessionRepositoryInterface $sessions Хранилище сессий
     */
    public function __construct(private readonly HhSessionRepositoryInterface $sessions)
    {
    }

    /**
     * Читает состояние подключения.
     *
     * @param HhConnectionStatusQuery $query Владелец
     * @return HhConnectionStatusResult Состояние подключения
     */
    public function getStatus(HhConnectionStatusQuery $query): HhConnectionStatusResult
    {
        $session = $this->sessions->findByUserId($query->userId);

        return $session === null
            ? new HhConnectionStatusResult(false, null, null)
            : new HhConnectionStatusResult(true, $session->contactType, $session->expiresAt);
    }
}
