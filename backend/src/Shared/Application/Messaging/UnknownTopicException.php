<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

use RuntimeException;

/**
 * Для топика нет обработчика. Неудача постоянная: ошибка конфигурации, а не временный сбой.
 */
final class UnknownTopicException extends RuntimeException
{
}
