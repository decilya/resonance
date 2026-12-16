<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Исход подтверждения кода входа.
 */
enum AuthVerifyStatus
{
    /** Вход выполнен. */
    case Connected;

    /** Код неверный. */
    case InvalidCode;

    /** hh.ru показал проверку на робота. */
    case Captcha;

    /** Браузерный процесс или hh.ru недоступны. */
    case Unavailable;
}
