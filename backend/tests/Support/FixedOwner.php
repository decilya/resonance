<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\OwnerProviderInterface;

/**
 * Владелец для тестов: фиксированный номер.
 */
final class FixedOwner implements OwnerProviderInterface
{
    public const ID = 'owner-1';

    /**
     * Номер владельца.
     *
     * @return string Номер
     */
    #[\Override]
    public function ownerId(): string
    {
        return self::ID;
    }
}
