<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use RuntimeException;

/**
 * Модель оценки недоступна: сеть, таймаут или ошибка сервера. Неудача временная.
 */
final class AiFilterUnavailableException extends RuntimeException
{
}
