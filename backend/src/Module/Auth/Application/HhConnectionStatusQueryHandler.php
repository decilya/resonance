<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\ConnectionMethod;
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

        if ($session === null) {
            return new HhConnectionStatusResult(false, null, null, null);
        }
        $method = $session->connectionMethod();

        // У вручную вставленной сессии контакта нет: условный тип не показываем, чтобы не выдавать его за настоящий.
        return new HhConnectionStatusResult(true, $method === ConnectionMethod::Code ? $session->contactType : null, $session->expiresAt, $method);
    }
}
