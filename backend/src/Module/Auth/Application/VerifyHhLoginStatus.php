<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Итог подтверждения кода для владельца.
 */
enum VerifyHhLoginStatus
{
    case Connected;
    case InvalidCode;
    case Captcha;
    case Unavailable;
    case NoPendingLogin;
}
