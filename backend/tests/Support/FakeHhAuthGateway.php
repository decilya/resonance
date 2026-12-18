<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Auth\Application\AuthStartOutcome;
use App\Module\Auth\Application\AuthVerifyOutcome;
use App\Module\Auth\Application\HhAuthGatewayInterface;
use App\Module\Auth\Application\PasswordLoginOutcome;
use App\Module\Auth\Application\PasswordLoginStatus;
use App\Module\Auth\Application\SessionCheckOutcome;
use App\Module\Auth\Domain\ContactType;

/**
 * Вход в hh.ru для тестов: заданные исходы и запись переданных данных.
 */
final class FakeHhAuthGateway implements HhAuthGatewayInterface
{
    /** @var list<string> Коды, которые «ввёл владелец» */
    public array $submittedCodes = [];

    public string $submittedLoginState = '';

    /** @var list<string> Пароли, с которыми вызывали вход (в тестах нужны, чтобы убедиться, что они дошли до шлюза и больше никуда) */
    public array $submittedPasswords = [];

    /**
     * @param AuthStartOutcome $startOutcome Исход начала входа
     * @param AuthVerifyOutcome $verifyOutcome Исход подтверждения кода
     * @param SessionCheckOutcome $checkOutcome Исход пробного запроса
     */
    public function __construct(
        private readonly AuthStartOutcome $startOutcome,
        private readonly AuthVerifyOutcome $verifyOutcome,
        private readonly SessionCheckOutcome $checkOutcome = SessionCheckOutcome::Valid,
        private readonly PasswordLoginOutcome $passwordOutcome = new PasswordLoginOutcome(PasswordLoginStatus::Unavailable),
    ) {
    }

    /**
     * Возвращает заданный исход начала входа.
     *
     * @param ContactType $contactType Тип контакта
     * @param string $contactValue Значение контакта
     * @return AuthStartOutcome Исход
     */
    #[\Override]
    public function requestCode(ContactType $contactType, string $contactValue): AuthStartOutcome
    {
        return $this->startOutcome;
    }

    /**
     * Запоминает код и возвращает заданный исход подтверждения.
     *
     * @param ContactType $contactType Тип контакта
     * @param string $contactValue Значение контакта
     * @param string $loginState Промежуточное состояние входа
     * @param string $code Код
     * @return AuthVerifyOutcome Исход
     */
    #[\Override]
    public function submitCode(ContactType $contactType, string $contactValue, string $loginState, string $code): AuthVerifyOutcome
    {
        $this->submittedCodes[] = $code;
        $this->submittedLoginState = $loginState;

        return $this->verifyOutcome;
    }

    /**
     * Возвращает заданный исход пробного запроса.
     *
     * @param string $storageState Состояние браузера
     * @return SessionCheckOutcome Исход
     */
    #[\Override]
    public function checkSession(string $storageState): SessionCheckOutcome
    {
        return $this->checkOutcome;
    }

    /**
     * Запоминает пароль и отдаёт заданный исход.
     *
     * @param ContactType $contactType Способ входа
     * @param string $contactValue Телефон или почта
     * @param string $password Пароль
     * @return PasswordLoginOutcome Заданный исход
     */
    #[\Override]
    public function loginWithPassword(ContactType $contactType, string $contactValue, string $password): PasswordLoginOutcome
    {
        $this->submittedPasswords[] = $password;

        return $this->passwordOutcome;
    }
}
