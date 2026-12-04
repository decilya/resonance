<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use RuntimeException;

/**
 * Сессия не расшифрована: повреждённые данные или другой ключ.
 */
final class SessionDecryptionFailedException extends RuntimeException
{
}
