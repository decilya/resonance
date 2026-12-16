<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\ContactType;

/**
 * Задание начать вход в hh.ru: запросить код на контакт владельца.
 */
final class StartHhLoginCommand
{
    /**
     * @param string $userId UUID владельца
     * @param ContactType $contactType Телефон или почта
     * @param string $contactValue Значение контакта
     * @param bool $riskAccepted Отметил ли владелец согласие с риском блокировки (нужно при первом подключении)
     */
    public function __construct(
        public readonly string $userId,
        public readonly ContactType $contactType,
        public readonly string $contactValue,
        public readonly bool $riskAccepted = false,
    ) {
    }
}
