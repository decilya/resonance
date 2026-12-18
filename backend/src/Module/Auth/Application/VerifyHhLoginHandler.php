<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Завершает вход в hh.ru: вводит код, шифрует данные браузера с версией ключа и сохраняет
 * (TZ 8.1.2). Прежняя сессия владельца заменяется, пауза отправки (если стояла из-за устаревшего
 * входа) снимается. Код нигде не сохраняется.
 */
final class VerifyHhLoginHandler
{
    /**
     * @param HhAuthGatewayInterface $gateway Вход в hh.ru
     * @param PendingLoginStoreInterface $pendingLogins Хранилище начатых входов
     * @param HhSessionConnector $connector Сохранение подключения
     */
    public function __construct(
        private readonly HhAuthGatewayInterface $gateway,
        private readonly PendingLoginStoreInterface $pendingLogins,
        private readonly HhSessionConnector $connector,
    ) {
    }

    /**
     * Вводит код и сохраняет сессию.
     *
     * @param VerifyHhLoginCommand $command Владелец и код
     * @return VerifyHhLoginResult Итог и срок сессии
     */
    public function verifyLogin(VerifyHhLoginCommand $command): VerifyHhLoginResult
    {
        try {
            $pendingLogin = $this->pendingLogins->recall($command->userId);
        } catch (NoPendingLoginException) {
            return new VerifyHhLoginResult(VerifyHhLoginStatus::NoPendingLogin, null);
        }

        $outcome = $this->gateway->submitCode($pendingLogin->contactType, $pendingLogin->contactValue, $pendingLogin->loginState, $command->code);

        switch ($outcome->status) {
            case AuthVerifyStatus::InvalidCode:
                // Вход остаётся начатым: код можно ввести ещё раз.
                return new VerifyHhLoginResult(VerifyHhLoginStatus::InvalidCode, null);
            case AuthVerifyStatus::Unavailable:
                return new VerifyHhLoginResult(VerifyHhLoginStatus::Unavailable, null);
            case AuthVerifyStatus::Captcha:
                $this->pendingLogins->forget($command->userId);

                return new VerifyHhLoginResult(VerifyHhLoginStatus::Captcha, null);
            case AuthVerifyStatus::Connected:
                break;
        }

        $this->connector->connect($command->userId, $pendingLogin->contactType->value, $pendingLogin->contactValue, $outcome->storageState, $outcome->expiresAt);
        $this->pendingLogins->forget($command->userId);

        return new VerifyHhLoginResult(VerifyHhLoginStatus::Connected, $outcome->expiresAt);
    }
}
