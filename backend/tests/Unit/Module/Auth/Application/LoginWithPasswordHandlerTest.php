<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\Application;

use App\Module\Auth\Application\AuthStartOutcome;
use App\Module\Auth\Application\AuthStartStatus;
use App\Module\Auth\Application\AuthVerifyOutcome;
use App\Module\Auth\Application\AuthVerifyStatus;
use App\Module\Auth\Application\HhSessionConnector;
use App\Module\Auth\Application\LoginWithPasswordCommand;
use App\Module\Auth\Application\LoginWithPasswordHandler;
use App\Module\Auth\Application\LoginWithPasswordStatus;
use App\Module\Auth\Application\PasswordLoginOutcome;
use App\Module\Auth\Application\PasswordLoginStatus;
use App\Module\Auth\Application\RiskConsentGuard;
use App\Module\Auth\Application\SessionCheckOutcome;
use App\Module\Auth\Application\VerifyHhLoginCommand;
use App\Module\Auth\Application\VerifyHhLoginHandler;
use App\Module\Auth\Application\VerifyHhLoginStatus;
use App\Module\Auth\Domain\ContactType;
use App\Module\Auth\Infrastructure\SodiumSessionCipher;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHhAuthGateway;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryPendingLoginStore;
use Tests\Support\InMemoryRiskConsentRepository;
use Tests\Support\InMemorySendingPause;
use Tests\Unit\Module\Auth\InMemoryHhSessionRepository;

/**
 * Тесты входа по логину и паролю (второй способ входа): подключение, дополнительный код, отказы, согласие с риском;
 * пароль доходит только до шлюза.
 */
final class LoginWithPasswordHandlerTest extends TestCase
{
    private const string USER_ID = '018f0000-0000-7000-8000-00000000aaaa';

    private const string STORAGE_STATE = '{"cookies":[{"name":"hhtoken","value":"abc","domain":".hh.ru"}]}';

    private const string PASSWORD = 'very-secret-password';

    private InMemoryHhSessionRepository $sessions;

    private InMemoryPendingLoginStore $pendingLogins;

    private InMemorySendingPause $pause;

    private InMemoryRiskConsentRepository $consents;

    private SodiumSessionCipher $cipher;

    /**
     * Готовит хранилища теста.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->sessions = new InMemoryHhSessionRepository();
        $this->pendingLogins = new InMemoryPendingLoginStore();
        $this->pause = new InMemorySendingPause();
        $this->consents = new InMemoryRiskConsentRepository();
        $this->cipher = new SodiumSessionCipher(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), 1);
    }

    /**
     * Верный пароль: данные браузера шифруются и сохраняются, пауза отправки снимается, начатого входа нет.
     *
     * @return void
     */
    public function testConnectedSavesEncryptedSessionAndResumesSending(): void
    {
        $this->pause->pause('вход устарел');
        $this->pendingLogins->remember(self::USER_ID, ContactType::Phone, '+79990000000', 'stale-state');
        $gateway = $this->gateway(new PasswordLoginOutcome(PasswordLoginStatus::Connected, self::STORAGE_STATE, new DateTimeImmutable('2027-01-15T00:00:00+00:00')));

        $result = $this->handler($gateway)->loginWithPassword($this->command());

        self::assertSame(LoginWithPasswordStatus::Connected, $result->status);
        self::assertSame('2027-01-15T00:00:00+00:00', $result->expiresAt?->format('c'));
        $saved = $this->sessions->findAll();
        self::assertCount(1, $saved);
        self::assertSame(self::STORAGE_STATE, $this->cipher->decrypt($saved[0]->blob));
        self::assertNotSame(self::STORAGE_STATE, $saved[0]->blob->ciphertext);
        self::assertFalse($this->pause->isPaused());
        self::assertSame([], $this->pendingLogins->pendingByUser);
        self::assertSame([self::PASSWORD], $gateway->submittedPasswords);
    }

    /**
     * hh.ru просит ещё и код: сессия не сохраняется, вход запоминается, и обычное подтверждение кода его завершает.
     *
     * @return void
     */
    public function testCodeRequiredContinuesWithRegularCodeVerification(): void
    {
        $gateway = $this->gateway(new PasswordLoginOutcome(PasswordLoginStatus::CodeRequired, loginState: 'state-after-password'));

        $result = $this->handler($gateway)->loginWithPassword($this->command());

        self::assertSame(LoginWithPasswordStatus::CodeRequired, $result->status);
        self::assertSame([], $this->sessions->findAll());
        self::assertSame('state-after-password', $this->pendingLogins->recall(self::USER_ID)->loginState);

        $verify = (new VerifyHhLoginHandler($gateway, $this->pendingLogins, $this->connector()))->verifyLogin(new VerifyHhLoginCommand(self::USER_ID, '123456'));

        self::assertSame(VerifyHhLoginStatus::Connected, $verify->status);
        self::assertSame('state-after-password', $gateway->submittedLoginState);
        self::assertCount(1, $this->sessions->findAll());
    }

    /**
     * Отказ, капча и недоступность: ничего не сохраняется и не запоминается.
     *
     * @return void
     */
    public function testRefusalsSaveNothing(): void
    {
        $expected = [
            [PasswordLoginStatus::InvalidCredentials, LoginWithPasswordStatus::InvalidCredentials],
            [PasswordLoginStatus::Captcha, LoginWithPasswordStatus::Captcha],
            [PasswordLoginStatus::Unavailable, LoginWithPasswordStatus::Unavailable],
        ];

        foreach ($expected as [$gatewayStatus, $handlerStatus]) {
            $result = $this->handler($this->gateway(new PasswordLoginOutcome($gatewayStatus)))->loginWithPassword($this->command());

            self::assertSame($handlerStatus, $result->status);
        }
        self::assertSame([], $this->sessions->findAll());
        self::assertSame([], $this->pendingLogins->pendingByUser);
    }

    /**
     * Без согласия с риском шлюз не вызывается: пароль никуда не уходит.
     *
     * @return void
     */
    public function testWithoutConsentPasswordIsNotSentAnywhere(): void
    {
        $this->consents->given = false;
        $gateway = $this->gateway(new PasswordLoginOutcome(PasswordLoginStatus::Connected, self::STORAGE_STATE));

        $result = $this->handler($gateway)->loginWithPassword($this->command());

        self::assertSame(LoginWithPasswordStatus::ConsentRequired, $result->status);
        self::assertSame([], $gateway->submittedPasswords);
        self::assertSame([], $this->sessions->findAll());
    }

    /**
     * Собирает обработчик входа по паролю.
     *
     * @param FakeHhAuthGateway $gateway Заготовка входа
     * @return LoginWithPasswordHandler Обработчик
     */
    private function handler(FakeHhAuthGateway $gateway): LoginWithPasswordHandler
    {
        return new LoginWithPasswordHandler($gateway, $this->pendingLogins, new RiskConsentGuard($this->consents), $this->connector());
    }

    /**
     * Собирает сохранение подключения.
     *
     * @return HhSessionConnector Сохранение подключения
     */
    private function connector(): HhSessionConnector
    {
        return new HhSessionConnector($this->cipher, $this->sessions, $this->pause, new ImmediateTransactionRunner());
    }

    /**
     * Заготовка входа с заданным исходом пароля; код подтверждается успешно.
     *
     * @param PasswordLoginOutcome $passwordOutcome Исход входа по паролю
     * @return FakeHhAuthGateway Заготовка
     */
    private function gateway(PasswordLoginOutcome $passwordOutcome): FakeHhAuthGateway
    {
        return new FakeHhAuthGateway(
            new AuthStartOutcome(AuthStartStatus::CodeSent, 'unused'),
            new AuthVerifyOutcome(AuthVerifyStatus::Connected, self::STORAGE_STATE, null),
            SessionCheckOutcome::Valid,
            $passwordOutcome,
        );
    }

    /**
     * Задание на вход.
     *
     * @return LoginWithPasswordCommand Задание
     */
    private function command(): LoginWithPasswordCommand
    {
        return new LoginWithPasswordCommand(self::USER_ID, ContactType::Phone, '+79990000000', self::PASSWORD);
    }
}
