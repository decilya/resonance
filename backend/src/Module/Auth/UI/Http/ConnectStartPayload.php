<?php

declare(strict_types=1);

namespace App\Module\Auth\UI\Http;

use App\Module\Auth\Domain\ContactType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса POST /hh/connect/start: чем входить и куда прислать код.
 */
final class ConnectStartPayload
{
    /**
     * @param ContactType $contactType Телефон или почта
     * @param string $contactValue Номер телефона или адрес почты
     * @param bool $acceptRisk Согласие с тем, что соглашение hh.ru запрещает массовые отклики и риск блокировки на владельце (обязательно при первом подключении)
     */
    public function __construct(
        public readonly ContactType $contactType,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public readonly string $contactValue,
        public readonly bool $acceptRisk = false,
    ) {
    }
}
