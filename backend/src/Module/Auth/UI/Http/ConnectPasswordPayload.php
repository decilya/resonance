<?php

declare(strict_types=1);

namespace App\Module\Auth\UI\Http;

use App\Module\Auth\Domain\ContactType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса «войти по логину и паролю» (второй способ входа).
 */
final class ConnectPasswordPayload
{
    /**
     * @param ContactType $contactType Способ входа: phone или email
     * @param string $contactValue Телефон или почта
     * @param string $password Пароль от hh.ru (не сохраняется)
     * @param bool $acceptRisk Согласие с риском блокировки (нужно при первом подключении)
     */
    public function __construct(
        public readonly ContactType $contactType,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public readonly string $contactValue,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        #[\SensitiveParameter]
        public readonly string $password,
        public readonly bool $acceptRisk = false,
    ) {
    }
}
