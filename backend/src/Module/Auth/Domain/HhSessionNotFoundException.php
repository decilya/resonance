<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

use RuntimeException;

/**
 * У владельца нет подключённой сессии hh.ru: нужно пройти вход по коду.
 */
final class HhSessionNotFoundException extends RuntimeException
{
}
