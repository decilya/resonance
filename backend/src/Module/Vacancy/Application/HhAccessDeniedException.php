<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use RuntimeException;

/**
 * hh.ru отказал в доступе открытому API: поиск нужно повторить через авторизованную сессию или браузер.
 */
final class HhAccessDeniedException extends RuntimeException
{
}
