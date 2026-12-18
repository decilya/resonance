<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\ContactType;

/**
 * Вход в hh.ru по коду через вспомогательный браузерный процесс. Пароль не запрашивается ни на одном шаге.
 * Сбои возвращаются статусом, а не исключением.
 */
interface HhAuthGatewayInterface
{
    /**
     * Открывает страницу входа, вводит контакт и запрашивает код.
     *
     * @param ContactType $contactType Телефон или почта
     * @param string $contactValue Значение контакта
     * @return AuthStartOutcome Исход и состояние незавершённого входа
     */
    public function requestCode(ContactType $contactType, string $contactValue): AuthStartOutcome;

    /**
     * Вводит код и завершает вход.
     *
     * @param ContactType $contactType Телефон или почта
     * @param string $contactValue Значение контакта
     * @param string $loginState Состояние незавершённого входа с прошлого шага
     * @param string $code Код из сообщения hh.ru (нигде не сохраняется и не попадает в журналы)
     * @return AuthVerifyOutcome Исход и данные браузера
     */
    public function submitCode(ContactType $contactType, string $contactValue, string $loginState, string $code): AuthVerifyOutcome;

    /**
     * Входит по логину и паролю (второй способ входа). Пароль используется один раз и не сохраняется.
     *
     * @param ContactType $contactType Способ входа
     * @param string $contactValue Телефон или почта
     * @param string $password Пароль
     * @return PasswordLoginOutcome Подключено, нужен код, отказ, капча либо недоступность
     */
    public function loginWithPassword(ContactType $contactType, string $contactValue, #[\SensitiveParameter] string $password): PasswordLoginOutcome;

    /**
     * Делает пробный запрос к hh.ru с данными входа.
     *
     * @param string $storageState Состояние браузера (JSON cookies)
     * @return SessionCheckOutcome Работает ли вход
     */
    public function checkSession(string $storageState): SessionCheckOutcome;
}
