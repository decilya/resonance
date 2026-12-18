<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Итог входа по логину и паролю.
 */
enum LoginWithPasswordStatus
{
    /** Нужно согласие с риском блокировки при первом подключении. */
    case ConsentRequired;

    /** Подключено. */
    case Connected;

    /** Логин или пароль не приняты. */
    case InvalidCredentials;

    /** hh.ru дополнительно запросил код: его нужно ввести так же, как при входе по коду. */
    case CodeRequired;

    /** hh.ru показал проверку на робота. */
    case Captcha;

    /** Процесс или hh.ru недоступны. */
    case Unavailable;
}
