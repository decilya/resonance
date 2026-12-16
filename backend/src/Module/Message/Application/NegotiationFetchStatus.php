<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

/**
 * Итог запроса переписки у hh.ru.
 */
enum NegotiationFetchStatus
{
    case Ok;
    case AuthExpired;
    case Captcha;
    case TemporaryFailure;
}
