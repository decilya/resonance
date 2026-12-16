<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\HhSessionRepositoryInterface;
use App\Shared\Domain\SendingPauseInterface;

/**
 * Отключает hh.ru: удаляет сессию и ставит отправку откликов на паузу до нового подключения.
 */
final class DisconnectHhHandler
{
    /**
     * @param HhSessionRepositoryInterface $sessions Хранилище сессий
     * @param SendingPauseInterface $sendingPause Пауза отправки
     */
    public function __construct(
        private readonly HhSessionRepositoryInterface $sessions,
        private readonly SendingPauseInterface $sendingPause,
    ) {
    }

    /**
     * Отключает владельца; повторное отключение безопасно.
     *
     * @param DisconnectHhCommand $command Владелец
     * @return DisconnectHhResult Был ли владелец подключён
     */
    public function disconnect(DisconnectHhCommand $command): DisconnectHhResult
    {
        $wasConnected = $this->sessions->findByUserId($command->userId) !== null;
        $this->sessions->deleteByUserId($command->userId);
        $this->sendingPause->pause('hh.ru отключён владельцем');

        return new DisconnectHhResult($wasConnected);
    }
}
