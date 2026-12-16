<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Итог начала входа для владельца.
 */
enum StartHhLoginStatus
{
    case ConsentRequired;
    case CodeSent;
    case Captcha;
    case Unavailable;
}
