<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use DateTimeImmutable;

/**
 * Результат входа по логину и паролю.
 */
final readonly class LoginWithPasswordResult
{
    /**
     * @param LoginWithPasswordStatus $status Итог
     * @param DateTimeImmutable|null $expiresAt Когда вход истекает; только при подключении, null — срок неизвестен
     */
    public function __construct(
        public LoginWithPasswordStatus $status,
        public ?DateTimeImmutable $expiresAt = null,
    ) {
    }
}
