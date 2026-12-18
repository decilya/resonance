<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use DateTimeImmutable;

/**
 * Ответ браузерного процесса на вход по паролю.
 */
final class PasswordLoginOutcome
{
    /**
     * @param PasswordLoginStatus $status Итог
     * @param string $storageState Данные браузера (JSON cookies); пусто, если вход не выполнен
     * @param DateTimeImmutable|null $expiresAt Когда вход истекает; null — срок неизвестен
     * @param string $loginState Состояние незавершённого входа; пусто, если код не запрашивался
     */
    public function __construct(
        public readonly PasswordLoginStatus $status,
        #[\SensitiveParameter]
        public readonly string $storageState = '',
        public readonly ?DateTimeImmutable $expiresAt = null,
        public readonly string $loginState = '',
    ) {
    }
}
