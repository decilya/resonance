<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Исход пробного запроса к hh.ru с вставленными данными входа (TZ 8.2).
 */
enum SessionCheckOutcome
{
    /** Вход работает. */
    case Valid;

    /** hh.ru не признал данные входа. */
    case Expired;

    /** Проверить не удалось: сеть, процесс или hh.ru недоступны. */
    case Unavailable;
}
