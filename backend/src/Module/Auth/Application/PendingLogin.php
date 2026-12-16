<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\ContactType;

/**
 * Начатый, но не завершённый вход: ждём код от владельца.
 */
final class PendingLogin
{
    /**
     * @param ContactType $contactType Телефон или почта
     * @param string $contactValue Значение контакта
     * @param string $loginState Состояние входа с первого шага
     */
    public function __construct(
        public readonly ContactType $contactType,
        public readonly string $contactValue,
        public readonly string $loginState,
    ) {
    }
}
