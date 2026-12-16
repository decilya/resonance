<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\ContactType;

/**
 * Хранилище начатых входов между запросом кода и его вводом. Запись живёт недолго.
 */
interface PendingLoginStoreInterface
{
    /**
     * Запоминает начатый вход, заменяя прежний.
     *
     * @param string $userId UUID владельца
     * @param ContactType $contactType Телефон или почта
     * @param string $contactValue Значение контакта
     * @param string $loginState Состояние входа
     * @return void
     */
    public function remember(string $userId, ContactType $contactType, string $contactValue, string $loginState): void;

    /**
     * Достаёт начатый вход.
     *
     * @param string $userId UUID владельца
     * @return PendingLogin Начатый вход
     * @throws NoPendingLoginException Если вход не начат или запись истекла
     */
    public function recall(string $userId): PendingLogin;

    /**
     * Забывает начатый вход.
     *
     * @param string $userId UUID владельца
     * @return void
     */
    public function forget(string $userId): void;
}
