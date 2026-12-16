<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Согласие владельца с тем, что соглашение hh.ru запрещает массовые отклики и риск блокировки аккаунта лежит на нём
 * (TZ 13, «Ограничения и ответственность»). Отмечается один раз, при первом подключении.
 */
interface RiskConsentRepositoryInterface
{
    /**
     * Давал ли владелец согласие.
     *
     * @param string $userId UUID владельца
     * @return bool true, если согласие уже отмечено
     */
    public function hasConsent(string $userId): bool;

    /**
     * Отмечает согласие владельца (момент фиксируется, повторная отметка его не меняет).
     *
     * @param string $userId UUID владельца
     * @return void
     */
    public function giveConsent(string $userId): void;
}
