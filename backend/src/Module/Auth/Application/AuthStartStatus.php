<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Исход запроса кода входа у hh.ru.
 */
enum AuthStartStatus
{
    /** hh.ru отправил код владельцу. */
    case CodeSent;

    /** hh.ru показал проверку на робота. */
    case Captcha;

    /** Браузерный процесс или hh.ru недоступны. */
    case Unavailable;
}
