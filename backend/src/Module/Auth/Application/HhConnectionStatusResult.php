<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use DateTimeImmutable;

/**
 * Состояние подключения hh.ru для страницы подключения.
 */
final class HhConnectionStatusResult
{
    /**
     * @param bool $connected Подключён ли владелец
     * @param string|null $contactType Тип контакта входа (phone, email); null, если не подключён
     * @param DateTimeImmutable|null $expiresAt Срок сессии; null, если не подключён или срок неизвестен
     */
    public function __construct(
        public readonly bool $connected,
        public readonly ?string $contactType,
        public readonly ?DateTimeImmutable $expiresAt,
    ) {
    }
}
