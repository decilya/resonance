<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use RuntimeException;

/**
 * hh.ru временно недоступен или вернул неожиданный ответ. Неудача временная: сообщение идёт на повтор.
 */
final class HhApiUnavailableException extends RuntimeException
{
}
