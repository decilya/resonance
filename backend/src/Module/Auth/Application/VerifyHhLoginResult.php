<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use DateTimeImmutable;

/**
 * Результат подтверждения кода входа.
 */
final readonly class VerifyHhLoginResult
{
    /**
     * @param VerifyHhLoginStatus $status Итог
     * @param DateTimeImmutable|null $expiresAt Срок сессии при успехе; null, если неизвестен или вход не выполнен
     */
    public function __construct(
        public VerifyHhLoginStatus $status,
        public ?DateTimeImmutable $expiresAt,
    ) {
    }
}
