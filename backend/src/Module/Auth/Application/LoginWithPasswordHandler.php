<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Второй способ входа в hh.ru: по логину и паролю (первый — по коду из сообщения). Пароль уходит браузерному процессу,
 * который получает данные браузера; ни здесь, ни в базе, ни в журнале пароль не сохраняется: при потере входа его
 * придётся ввести снова. Если hh.ru дополнительно просит код, вход продолжается обычным подтверждением кода.
 */
final class LoginWithPasswordHandler
{
    /**
     * @param HhAuthGatewayInterface $gateway Вход в hh.ru
     * @param PendingLoginStoreInterface $pendingLogins Хранилище начатых входов (для дополнительного кода)
     * @param RiskConsentGuard $consentGuard Согласие с риском при первом подключении
     * @param HhSessionConnector $connector Сохранение подключения
     */
    public function __construct(
        private readonly HhAuthGatewayInterface $gateway,
        private readonly PendingLoginStoreInterface $pendingLogins,
        private readonly RiskConsentGuard $consentGuard,
        private readonly HhSessionConnector $connector,
    ) {
    }

    /**
     * Входит по логину и паролю.
     *
     * @param LoginWithPasswordCommand $command Владелец, логин и пароль
     * @return LoginWithPasswordResult Подключено, нужен код, отказ либо недоступность
     */
    public function loginWithPassword(LoginWithPasswordCommand $command): LoginWithPasswordResult
    {
        if (!$this->consentGuard->isSatisfied($command->userId, $command->riskAccepted)) {
            return new LoginWithPasswordResult(LoginWithPasswordStatus::ConsentRequired);
        }

        $outcome = $this->gateway->loginWithPassword($command->contactType, $command->contactValue, $command->password);

        return match ($outcome->status) {
            PasswordLoginStatus::Connected => $this->connect($command, $outcome),
            PasswordLoginStatus::CodeRequired => $this->continueWithCode($command, $outcome),
            PasswordLoginStatus::InvalidCredentials => new LoginWithPasswordResult(LoginWithPasswordStatus::InvalidCredentials),
            PasswordLoginStatus::Captcha => new LoginWithPasswordResult(LoginWithPasswordStatus::Captcha),
            PasswordLoginStatus::Unavailable => new LoginWithPasswordResult(LoginWithPasswordStatus::Unavailable),
        };
    }

    /**
     * Сохраняет подключение после успешного входа.
     *
     * @param LoginWithPasswordCommand $command Задание
     * @param PasswordLoginOutcome $outcome Ответ процесса с данными браузера
     * @return LoginWithPasswordResult Итог «подключено»
     */
    private function connect(LoginWithPasswordCommand $command, PasswordLoginOutcome $outcome): LoginWithPasswordResult
    {
        $this->connector->connect($command->userId, $command->contactType->value, $command->contactValue, $outcome->storageState, $outcome->expiresAt);
        $this->pendingLogins->forget($command->userId);

        return new LoginWithPasswordResult(LoginWithPasswordStatus::Connected, $outcome->expiresAt);
    }

    /**
     * Запоминает незавершённый вход: дальше владелец вводит код через обычное подтверждение.
     *
     * @param LoginWithPasswordCommand $command Задание
     * @param PasswordLoginOutcome $outcome Ответ процесса с состоянием входа
     * @return LoginWithPasswordResult Итог «нужен код»
     */
    private function continueWithCode(LoginWithPasswordCommand $command, PasswordLoginOutcome $outcome): LoginWithPasswordResult
    {
        $this->pendingLogins->remember($command->userId, $command->contactType, $command->contactValue, $outcome->loginState);

        return new LoginWithPasswordResult(LoginWithPasswordStatus::CodeRequired);
    }
}
