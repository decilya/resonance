<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\OwnerProviderInterface;

/**
 * Владелец для тестов: фиксированный номер.
 */
final class FixedOwner implements OwnerProviderInterface
{
    public const string ID = 'owner-1';

    /**
     * @param string $ownerId Номер владельца; по умолчанию условный
     */
    public function __construct(private readonly string $ownerId = self::ID)
    {
    }

    /**
     * Номер владельца.
     *
     * @return string Номер
     */
    #[\Override]
    public function ownerId(): string
    {
        return $this->ownerId;
    }
}
