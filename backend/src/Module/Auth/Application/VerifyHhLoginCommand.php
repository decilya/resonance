<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Задание завершить вход: ввести код из сообщения hh.ru.
 */
final class VerifyHhLoginCommand
{
    /**
     * @param string $userId UUID владельца
     * @param string $code Код из сообщения hh.ru; нигде не сохраняется и не попадает в журналы
     */
    public function __construct(
        public readonly string $userId,
        #[\SensitiveParameter]
        public readonly string $code,
    ) {
    }
}
