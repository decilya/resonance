<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\RiskConsentRepositoryInterface;
use Doctrine\DBAL\Connection;

/**
 * Согласие с риском в таблице user_settings (столбец hh_risk_consent_at); общая запись настроек, у модуля свой столбец.
 */
final class DoctrineRiskConsentRepository implements RiskConsentRepositoryInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Проверяет, отмечено ли согласие.
     *
     * @param string $userId UUID владельца
     * @return bool true, если согласие отмечено
     */
    #[\Override]
    public function hasConsent(string $userId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM user_settings WHERE user_id = :userId AND hh_risk_consent_at IS NOT NULL', ['userId' => $userId]) !== false;
    }

    /**
     * Отмечает согласие; запись настроек создаётся, если её ещё нет.
     *
     * @param string $userId UUID владельца
     * @return void
     */
    #[\Override]
    public function giveConsent(string $userId): void
    {
        $this->connection->executeStatement(
            'INSERT INTO user_settings (user_id, hh_risk_consent_at) VALUES (:userId, NOW())
             ON CONFLICT (user_id) DO UPDATE SET hh_risk_consent_at = COALESCE(user_settings.hh_risk_consent_at, NOW())',
            ['userId' => $userId],
        );
    }
}
