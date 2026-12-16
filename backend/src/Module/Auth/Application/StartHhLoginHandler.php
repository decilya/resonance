<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Начинает вход в hh.ru: просит браузерный процесс запросить код и запоминает незавершённый вход (TZ 8.1.1).
 */
final class StartHhLoginHandler
{
    /**
     * @param HhAuthGatewayInterface $gateway Вход в hh.ru
     * @param PendingLoginStoreInterface $pendingLogins Хранилище начатых входов
     * @param RiskConsentGuard $consentGuard Согласие с риском при первом подключении
     */
    public function __construct(
        private readonly HhAuthGatewayInterface $gateway,
        private readonly PendingLoginStoreInterface $pendingLogins,
        private readonly RiskConsentGuard $consentGuard,
    ) {
    }

    /**
     * Запрашивает код входа.
     *
     * @param StartHhLoginCommand $command Владелец и контакт
     * @return StartHhLoginResult Нужно согласие, код отправлен, капча или недоступно
     */
    public function startLogin(StartHhLoginCommand $command): StartHhLoginResult
    {
        if (!$this->consentGuard->isSatisfied($command->userId, $command->riskAccepted)) {
            return new StartHhLoginResult(StartHhLoginStatus::ConsentRequired);
        }

        $outcome = $this->gateway->requestCode($command->contactType, $command->contactValue);

        if ($outcome->status === AuthStartStatus::CodeSent) {
            $this->pendingLogins->remember($command->userId, $command->contactType, $command->contactValue, $outcome->loginState);
        }

        return new StartHhLoginResult(match ($outcome->status) {
            AuthStartStatus::CodeSent => StartHhLoginStatus::CodeSent,
            AuthStartStatus::Captcha => StartHhLoginStatus::Captcha,
            AuthStartStatus::Unavailable => StartHhLoginStatus::Unavailable,
        });
    }
}
