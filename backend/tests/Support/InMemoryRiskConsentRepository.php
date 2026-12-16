<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Auth\Domain\RiskConsentRepositoryInterface;

/**
 * Согласие с риском для тестов: хранится флагом.
 */
final class InMemoryRiskConsentRepository implements RiskConsentRepositoryInterface
{
    /**
     * @param bool $given Дано ли согласие с самого начала
     */
    public function __construct(public bool $given = true)
    {
    }

    /**
     * Дано ли согласие.
     *
     * @param string $userId Владелец
     * @return bool Флаг согласия
     */
    #[\Override]
    public function hasConsent(string $userId): bool
    {
        return $this->given;
    }

    /**
     * Отмечает согласие.
     *
     * @param string $userId Владелец
     * @return void
     */
    #[\Override]
    public function giveConsent(string $userId): void
    {
        $this->given = true;
    }
}
