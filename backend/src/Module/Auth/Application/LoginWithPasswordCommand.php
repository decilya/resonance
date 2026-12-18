<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\ContactType;

/**
 * Задание войти в hh.ru по логину (телефон или почта) и паролю. Пароль нигде не сохраняется.
 */
final readonly class LoginWithPasswordCommand
{
    /**
     * @param string $userId UUID владельца
     * @param ContactType $contactType Способ входа
     * @param string $contactValue Телефон или почта
     * @param string $password Пароль от hh.ru: используется один раз и не хранится
     * @param bool $riskAccepted Владелец подтвердил согласие с риском блокировки
     */
    public function __construct(
        public string $userId,
        public ContactType $contactType,
        public string $contactValue,
        #[\SensitiveParameter]
        public string $password,
        public bool $riskAccepted = false,
    ) {
    }
}
