<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Итог входа по паролю на стороне браузерного процесса.
 */
enum PasswordLoginStatus
{
    /** Вход выполнен, данные браузера получены. */
    case Connected;

    /** hh.ru не принял логин или пароль. */
    case InvalidCredentials;

    /** hh.ru дополнительно запросил код: вход продолжается по коду. */
    case CodeRequired;

    /** hh.ru показал проверку на робота. */
    case Captcha;

    /** Процесс или hh.ru недоступны. */
    case Unavailable;
}
