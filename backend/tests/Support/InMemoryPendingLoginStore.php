<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Auth\Application\NoPendingLoginException;
use App\Module\Auth\Application\PendingLogin;
use App\Module\Auth\Application\PendingLoginStoreInterface;
use App\Module\Auth\Domain\ContactType;

/**
 * Хранилище начатых входов для тестов.
 */
final class InMemoryPendingLoginStore implements PendingLoginStoreInterface
{
    /** @var array<string, PendingLogin> */
    public array $pendingByUser = [];

    /**
     * Запоминает начатый вход.
     *
     * @param string $userId Владелец
     * @param ContactType $contactType Тип контакта
     * @param string $contactValue Значение контакта
     * @param string $loginState Промежуточное состояние
     * @return void
     */
    #[\Override]
    public function remember(string $userId, ContactType $contactType, string $contactValue, string $loginState): void
    {
        $this->pendingByUser[$userId] = new PendingLogin($contactType, $contactValue, $loginState);
    }

    /**
     * Достаёт начатый вход.
     *
     * @param string $userId Владелец
     * @return PendingLogin Вход
     * @throws NoPendingLoginException Если вход не начинался
     */
    #[\Override]
    public function recall(string $userId): PendingLogin
    {
        return $this->pendingByUser[$userId] ?? throw new NoPendingLoginException('Вход не начат');
    }

    /**
     * Забывает начатый вход.
     *
     * @param string $userId Владелец
     * @return void
     */
    #[\Override]
    public function forget(string $userId): void
    {
        unset($this->pendingByUser[$userId]);
    }
}
