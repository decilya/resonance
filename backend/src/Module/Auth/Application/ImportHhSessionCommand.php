<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Задание подключить hh.ru вручную вставленными данными браузера (TZ 8.2).
 */
final class ImportHhSessionCommand
{
    /**
     * @param string $userId UUID владельца
     * @param string $storageStateJson Вставленный JSON состояния браузера
     */
    public function __construct(
        public readonly string $userId,
        #[\SensitiveParameter]
        public readonly string $storageStateJson,
    ) {
    }
}
