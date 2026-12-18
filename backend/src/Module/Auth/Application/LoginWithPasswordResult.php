<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use DateTimeImmutable;

/**
 * Результат входа по логину и паролю.
 */
final class LoginWithPasswordResult
{
    /**
     * @param LoginWithPasswordStatus $status Итог
     * @param DateTimeImmutable|null $expiresAt Когда вход истекает; только при подключении, null — срок неизвестен
     */
    public function __construct(
        public readonly LoginWithPasswordStatus $status,
        public readonly ?DateTimeImmutable $expiresAt = null,
    ) {
    }
}
