<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Задание подключить hh.ru вручную вставленными данными браузера (TZ 8.2).
 */
final readonly class ImportHhSessionCommand
{
    /**
     * @param string $userId UUID владельца
     * @param string $storageStateJson Вставленный JSON состояния браузера
     * @param bool $riskAccepted Отметил ли владелец согласие с риском блокировки (нужно при первом подключении)
     */
    public function __construct(
        public string $userId,
        #[\SensitiveParameter]
        public string $storageStateJson,
        public bool $riskAccepted = false,
    ) {
    }
}
