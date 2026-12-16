<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use DateTimeImmutable;

/**
 * Итог подтверждения кода: исход, состояние браузера после входа и срок сессии.
 */
final class AuthVerifyOutcome
{
    /**
     * @param AuthVerifyStatus $status Исход
     * @param string $storageState Состояние браузера (JSON cookies); пусто, если вход не выполнен
     * @param DateTimeImmutable|null $expiresAt Когда сессия истекает; null, если hh.ru срок не сообщил
     */
    public function __construct(
        public readonly AuthVerifyStatus $status,
        public readonly string $storageState,
        public readonly ?DateTimeImmutable $expiresAt,
    ) {
    }
}
