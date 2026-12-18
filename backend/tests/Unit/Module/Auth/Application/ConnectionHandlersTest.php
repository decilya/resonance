<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\Application;

use App\Module\Auth\Application\AuthStartOutcome;
use App\Module\Auth\Application\AuthStartStatus;
use App\Module\Auth\Application\AuthVerifyOutcome;
use App\Module\Auth\Application\AuthVerifyStatus;
use App\Module\Auth\Application\DisconnectHhCommand;
use App\Module\Auth\Application\DisconnectHhHandler;
use App\Module\Auth\Application\HhConnectionStatusQuery;
use App\Module\Auth\Application\HhConnectionStatusQueryHandler;
use App\Module\Auth\Application\HhSessionConnector;
use App\Module\Auth\Application\ImportHhSessionCommand;
use App\Module\Auth\Application\ImportHhSessionHandler;
use App\Module\Auth\Application\ImportHhSessionStatus;
use App\Module\Auth\Application\RiskConsentGuard;
use App\Module\Auth\Application\SessionCheckOutcome;
use App\Module\Auth\Application\StartHhLoginCommand;
use App\Module\Auth\Application\StartHhLoginHandler;
use App\Module\Auth\Application\StartHhLoginStatus;
use App\Module\Auth\Application\VerifyHhLoginCommand;
use App\Module\Auth\Application\VerifyHhLoginHandler;
use App\Module\Auth\Application\VerifyHhLoginStatus;
use App\Module\Auth\Domain\ConnectionMethod;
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
 * Тесты обработчиков подключения hh.ru: вход по коду, ручной импорт, отключение, состояние (TZ 8.1, 8.2).
 */
final class ConnectionHandlersTest extends TestCase
{
    private const string USER_ID = '018f0000-0000-7000-8000-00000000aaaa';

    private const string STORAGE_STATE = '{"cookies":[{"name":"hhtoken","value":"abc","domain":".hh.ru"}]}';

    private InMemoryHhSessionRepository $sessions;

    private InMemoryPendingLoginStore $pendingLogins;

    private InMemorySendingPause $pause;

    private SodiumSessionCipher $cipher;

    private InMemoryRiskConsentRepository $consents;

    /**
     * Готовит хранилища и шифратор.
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
     * Начало входа: код запрошен, промежуточное состояние запомнено до ввода кода.
     *
     * @return void
     */
    public function testStartRemembersLoginAndReportsCodeSent(): void
    {
        $gateway = $this->gateway(startStatus: AuthStartStatus::CodeSent);

        $result = (new StartHhLoginHandler($gateway, $this->pendingLogins, new RiskConsentGuard($this->consents)))->startLogin(new StartHhLoginCommand(self::USER_ID, ContactType::Phone, '+79990000000'));

        self::assertSame(StartHhLoginStatus::CodeSent, $result->status);
        self::assertSame('login-state-1', $this->pendingLogins->recall(self::USER_ID)->loginState);
        self::assertSame('+79990000000', $this->pendingLogins->recall(self::USER_ID)->contactValue);
    }

    /**
     * Капча при начале входа: ничего не запоминается, статус «капча».
     *
     * @return void
     */
    public function testStartCaptchaRemembersNothing(): void
    {
        $gateway = $this->gateway(startStatus: AuthStartStatus::Captcha);

        $result = (new StartHhLoginHandler($gateway, $this->pendingLogins, new RiskConsentGuard($this->consents)))->startLogin(new StartHhLoginCommand(self::USER_ID, ContactType::Email, 'a@b.c'));

        self::assertSame(StartHhLoginStatus::Captcha, $result->status);
        self::assertSame([], $this->pendingLogins->pendingByUser);
    }

    /**
     * Верный код: данные браузера шифруются и сохраняются, пауза отправки снимается,
     * начатый вход забывается.
     *
     * @return void
     */
    public function testVerifyStoresEncryptedSessionAndResumesSending(): void
    {
        $this->pause->pause('Данные входа устарели');
        $this->pendingLogins->remember(self::USER_ID, ContactType::Phone, '+79990000000', 'login-state-1');
        $gateway = $this->gateway(verifyStatus: AuthVerifyStatus::Connected);

        $result = $this->verifyHandler($gateway)->verifyLogin(new VerifyHhLoginCommand(self::USER_ID, '123456'));

        self::assertSame(VerifyHhLoginStatus::Connected, $result->status);
        self::assertSame('2027-01-15T00:00:00+00:00', $result->expiresAt?->format(DATE_ATOM));
        self::assertSame(['123456'], $gateway->submittedCodes);
        self::assertSame('login-state-1', $gateway->submittedLoginState);
        $stored = $this->sessions->getByUserId(self::USER_ID);
        self::assertSame(self::STORAGE_STATE, $this->cipher->decrypt($stored->blob));
        self::assertFalse($this->pause->isPaused());
        self::assertSame([], $this->pendingLogins->pendingByUser);
    }

    /**
     * Повторное подключение заменяет прежнюю сессию, а не плодит новые.
     *
     * @return void
     */
    public function testReconnectReplacesPreviousSession(): void
    {
        $gateway = $this->gateway(verifyStatus: AuthVerifyStatus::Connected);
        $handler = $this->verifyHandler($gateway);
        $this->pendingLogins->remember(self::USER_ID, ContactType::Phone, '+79990000000', 's');
        $handler->verifyLogin(new VerifyHhLoginCommand(self::USER_ID, '111111'));
        $this->pendingLogins->remember(self::USER_ID, ContactType::Phone, '+79990000000', 's');

        $handler->verifyLogin(new VerifyHhLoginCommand(self::USER_ID, '222222'));

        self::assertCount(1, $this->sessions->findAll());
    }

    /**
     * Неверный код: сессия не сохраняется, вход остаётся начатым — можно ввести код ещё раз.
     *
     * @return void
     */
    public function testInvalidCodeKeepsLoginPendingAndSavesNothing(): void
    {
        $this->pendingLogins->remember(self::USER_ID, ContactType::Phone, '+79990000000', 'login-state-1');

        $result = $this->verifyHandler($this->gateway(verifyStatus: AuthVerifyStatus::InvalidCode))->verifyLogin(new VerifyHhLoginCommand(self::USER_ID, '000000'));

        self::assertSame(VerifyHhLoginStatus::InvalidCode, $result->status);
        self::assertSame([], $this->sessions->findAll());
        self::assertArrayHasKey(self::USER_ID, $this->pendingLogins->pendingByUser);
    }

    /**
     * Подтверждение без начатого входа — отдельный статус, а не исключение.
     *
     * @return void
     */
    public function testVerifyWithoutStartedLoginReportsNoPendingLogin(): void
    {
        $result = $this->verifyHandler($this->gateway())->verifyLogin(new VerifyHhLoginCommand(self::USER_ID, '123456'));

        self::assertSame(VerifyHhLoginStatus::NoPendingLogin, $result->status);
    }

    /**
     * Ручной импорт: форма проверена, пробный запрос прошёл — сессия зашифрована и сохранена, пауза снята.
     *
     * @return void
     */
    public function testImportStoresSessionAfterProbe(): void
    {
        $this->pause->pause('Данные входа устарели');
        $gateway = $this->gateway(checkOutcome: SessionCheckOutcome::Valid);

        $result = $this->importHandler($gateway)->importSession(new ImportHhSessionCommand(self::USER_ID, self::STORAGE_STATE));

        self::assertSame(ImportHhSessionStatus::Connected, $result->status);
        self::assertSame(self::STORAGE_STATE, $this->cipher->decrypt($this->sessions->getByUserId(self::USER_ID)->blob));
        self::assertFalse($this->pause->isPaused());
    }

    /**
     * Мусор вместо данных браузера отвергается до шифрования и обращения к hh.ru.
     *
     * @return void
     */
    public function testImportRejectsMalformedState(): void
    {
        $result = $this->importHandler($this->gateway())->importSession(new ImportHhSessionCommand(self::USER_ID, 'не json'));

        self::assertSame(ImportHhSessionStatus::InvalidFormat, $result->status);
        self::assertSame([], $this->sessions->findAll());
    }

    /**
     * Если пробный запрос показал, что вход не работает, сессия не сохраняется.
     *
     * @return void
     */
    public function testImportWithRejectedProbeSavesNothing(): void
    {
        $result = $this->importHandler($this->gateway(checkOutcome: SessionCheckOutcome::Expired))->importSession(new ImportHhSessionCommand(self::USER_ID, self::STORAGE_STATE));

        self::assertSame(ImportHhSessionStatus::SessionRejected, $result->status);
        self::assertSame([], $this->sessions->findAll());
    }

    /**
     * Отключение удаляет сессию и ставит отправку на паузу; повтор безопасен.
     *
     * @return void
     */
    public function testDisconnectDeletesSessionAndPausesSending(): void
    {
        $this->importHandler($this->gateway(checkOutcome: SessionCheckOutcome::Valid))->importSession(new ImportHhSessionCommand(self::USER_ID, self::STORAGE_STATE));
        $handler = new DisconnectHhHandler($this->sessions, $this->pause);

        $first = $handler->disconnect(new DisconnectHhCommand(self::USER_ID));
        $second = $handler->disconnect(new DisconnectHhCommand(self::USER_ID));

        self::assertTrue($first->wasConnected);
        self::assertFalse($second->wasConnected);
        self::assertSame([], $this->sessions->findAll());
        self::assertTrue($this->pause->isPaused());
    }

    /**
     * Состояние подключения: до подключения «не подключено», после — тип контакта и срок.
     *
     * @return void
     */
    public function testStatusReflectsConnection(): void
    {
        $handler = new HhConnectionStatusQueryHandler($this->sessions);
        self::assertFalse($handler->getStatus(new HhConnectionStatusQuery(self::USER_ID))->connected);

        $this->pendingLogins->remember(self::USER_ID, ContactType::Email, 'me@example.com', 's');
        $this->verifyHandler($this->gateway(verifyStatus: AuthVerifyStatus::Connected))->verifyLogin(new VerifyHhLoginCommand(self::USER_ID, '123456'));

        $status = $handler->getStatus(new HhConnectionStatusQuery(self::USER_ID));
        self::assertTrue($status->connected);
        self::assertSame('email', $status->contactType);
        self::assertSame('2027-01-15T00:00:00+00:00', $status->expiresAt?->format(DATE_ATOM));
    }

    /**
     * Вручную вставленная сессия показывается как «импорт» без выдуманного типа контакта.
     *
     * @return void
     */
    public function testImportedSessionIsReportedAsImportWithoutContactType(): void
    {
        $this->importHandler($this->gateway())->importSession(new ImportHhSessionCommand(self::USER_ID, self::STORAGE_STATE));

        $status = (new HhConnectionStatusQueryHandler($this->sessions))->getStatus(new HhConnectionStatusQuery(self::USER_ID));

        self::assertTrue($status->connected);
        self::assertNull($status->contactType);
        self::assertSame(ConnectionMethod::Import, $status->connectionMethod);
    }

    /**
     * Первое подключение без согласия с риском: ни код не запрашивается, ни данные не принимаются.
     *
     * @return void
     */
    public function testFirstConnectionRequiresRiskConsent(): void
    {
        $this->consents->given = false;
        $gateway = $this->gateway();

        $start = (new StartHhLoginHandler($gateway, $this->pendingLogins, new RiskConsentGuard($this->consents)))
            ->startLogin(new StartHhLoginCommand(self::USER_ID, ContactType::Phone, '+79990000000'));
        $import = $this->importHandler($gateway)->importSession(new ImportHhSessionCommand(self::USER_ID, self::STORAGE_STATE));

        self::assertSame(StartHhLoginStatus::ConsentRequired, $start->status);
        self::assertSame(ImportHhSessionStatus::ConsentRequired, $import->status);
        self::assertSame([], $this->pendingLogins->pendingByUser);
        self::assertSame([], $this->sessions->findAll());
    }

    /**
     * Отметка согласия в запросе запоминается: дальше его просить не нужно.
     *
     * @return void
     */
    public function testAcceptingRiskIsRememberedForNextConnections(): void
    {
        $this->consents->given = false;

        $first = (new StartHhLoginHandler($this->gateway(), $this->pendingLogins, new RiskConsentGuard($this->consents)))
            ->startLogin(new StartHhLoginCommand(self::USER_ID, ContactType::Phone, '+79990000000', riskAccepted: true));
        $second = (new StartHhLoginHandler($this->gateway(), $this->pendingLogins, new RiskConsentGuard($this->consents)))
            ->startLogin(new StartHhLoginCommand(self::USER_ID, ContactType::Phone, '+79990000000'));

        self::assertSame(StartHhLoginStatus::CodeSent, $first->status);
        self::assertSame(StartHhLoginStatus::CodeSent, $second->status);
        self::assertTrue($this->consents->given);
    }

    /**
     * Строит заготовку входа с заданными исходами.
     *
     * @param AuthStartStatus $startStatus Исход начала входа
     * @param AuthVerifyStatus $verifyStatus Исход подтверждения
     * @param SessionCheckOutcome $checkOutcome Исход пробного запроса
     * @return FakeHhAuthGateway Заготовка
     */
    private function gateway(
        AuthStartStatus $startStatus = AuthStartStatus::CodeSent,
        AuthVerifyStatus $verifyStatus = AuthVerifyStatus::Connected,
        SessionCheckOutcome $checkOutcome = SessionCheckOutcome::Valid,
    ): FakeHhAuthGateway {
        return new FakeHhAuthGateway(
            new AuthStartOutcome($startStatus, 'login-state-1'),
            new AuthVerifyOutcome($verifyStatus, self::STORAGE_STATE, new DateTimeImmutable('2027-01-15T00:00:00+00:00')),
            $checkOutcome,
        );
    }

    /**
     * Собирает обработчик подтверждения кода.
     *
     * @param FakeHhAuthGateway $gateway Заготовка входа
     * @return VerifyHhLoginHandler Обработчик
     */
    private function verifyHandler(FakeHhAuthGateway $gateway): VerifyHhLoginHandler
    {
        return new VerifyHhLoginHandler($gateway, $this->pendingLogins, $this->connector());
    }

    /**
     * Собирает обработчик импорта.
     *
     * @param FakeHhAuthGateway $gateway Заготовка входа
     * @return ImportHhSessionHandler Обработчик
     */
    private function importHandler(FakeHhAuthGateway $gateway): ImportHhSessionHandler
    {
        return new ImportHhSessionHandler($gateway, new RiskConsentGuard($this->consents), $this->connector());
    }

    /**
     * Собирает сохранение подключения над хранилищами теста.
     *
     * @return HhSessionConnector Сохранение подключения
     */
    private function connector(): HhSessionConnector
    {
        return new HhSessionConnector($this->cipher, $this->sessions, $this->pause, new ImmediateTransactionRunner());
    }
}
