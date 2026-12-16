<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use RuntimeException;

/**
 * Языковая модель недоступна: сеть, таймаут, ошибка сервера, нет ключа. Неудача временная.
 */
class LlmUnavailableException extends RuntimeException
{
}
