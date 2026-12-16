<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use RuntimeException;

/**
 * Вход не начат или время ожидания кода истекло.
 */
final class NoPendingLoginException extends RuntimeException
{
}
