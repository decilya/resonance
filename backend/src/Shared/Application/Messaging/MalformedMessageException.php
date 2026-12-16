<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

use RuntimeException;

/**
 * Сообщение нельзя разобрать (не JSON, нет обязательных полей). Неудача постоянная: повторять бессмысленно.
 */
final class MalformedMessageException extends RuntimeException
{
}
