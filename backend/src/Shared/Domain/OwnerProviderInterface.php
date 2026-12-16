<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Владелец системы. В первой версии пользователь один; структура готова к нескольким (TZ, таблица users).
 */
interface OwnerProviderInterface
{
    /**
     * Возвращает идентификатор владельца.
     *
     * @return string UUID владельца
     */
    public function ownerId(): string;
}
