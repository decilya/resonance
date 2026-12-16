<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\RiskConsentRepositoryInterface;

/**
 * Требует согласие владельца с риском до первого подключения hh.ru и запоминает его при отметке.
 */
final class RiskConsentGuard
{
    /**
     * @param RiskConsentRepositoryInterface $consents Хранилище согласий
     */
    public function __construct(private readonly RiskConsentRepositoryInterface $consents)
    {
    }

    /**
     * Проверяет, что подключение можно продолжать: согласие уже есть либо владелец отметил его сейчас.
     *
     * @param string $userId UUID владельца
     * @param bool $riskAccepted Отметил ли владелец согласие в этом запросе
     * @return bool true, если можно продолжать; false — нужно согласие
     */
    public function isSatisfied(string $userId, bool $riskAccepted): bool
    {
        if ($this->consents->hasConsent($userId)) {
            return true;
        }
        if (!$riskAccepted) {
            return false;
        }
        $this->consents->giveConsent($userId);

        return true;
    }
}
