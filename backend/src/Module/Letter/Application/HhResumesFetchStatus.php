<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Исход получения резюме с hh.ru.
 */
enum HhResumesFetchStatus
{
    /** Резюме получены. */
    case Ok;

    /** Данные входа устарели: нужно переподключиться. */
    case AuthExpired;

    /** hh.ru показал проверку на робота. */
    case Captcha;

    /** Процесс или hh.ru недоступны. */
    case Unavailable;
}
