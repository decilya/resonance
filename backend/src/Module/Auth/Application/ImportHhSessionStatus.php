<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Итог ручного подключения.
 */
enum ImportHhSessionStatus
{
    case ConsentRequired;
    case Connected;
    case InvalidFormat;
    case SessionRejected;
    case Unavailable;
}
