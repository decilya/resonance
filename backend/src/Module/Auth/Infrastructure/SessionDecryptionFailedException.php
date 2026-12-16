<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use RuntimeException;

/**
 * Сессию не удалось расшифровать: данные повреждены или блоб зашифрован другим ключом.
 */
final class SessionDecryptionFailedException extends RuntimeException
{
}
