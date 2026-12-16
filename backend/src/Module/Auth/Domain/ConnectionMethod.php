<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Как владелец подключил hh.ru.
 */
enum ConnectionMethod: string
{
    /** Вход по коду из сообщения hh.ru. */
    case Code = 'code';

    /** Ручная вставка данных браузера (запасной способ). */
    case Import = 'import';
}
