<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\UI;

use App\Module\Auth\Application\AuthStartOutcome;
use App\Module\Auth\Application\AuthStartStatus;
use App\Module\Auth\Application\AuthVerifyOutcome;
use App\Module\Auth\Application\AuthVerifyStatus;
use App\Module\Auth\Application\DisconnectHhHandler;
use App\Module\Auth\Application\HhConnectionStatusQueryHandler;
use App\Module\Auth\Application\HhSessionConnector;
use App\Module\Auth\Application\ImportHhSessionHandler;
use App\Module\Auth\Application\LoginWithPasswordHandler;
use App\Module\Auth\Application\PasswordLoginOutcome;
use App\Module\Auth\Application\PasswordLoginStatus;
use App\Module\Auth\Application\RiskConsentGuard;
use App\Module\Auth\Application\SessionCheckOutcome;
use App\Module\Auth\Application\StartHhLoginHandler;
use App\Module\Auth\Application\VerifyHhLoginHandler;
use App\Module\Auth\Domain\ContactType;
use App\Module\Auth\Infrastructure\SodiumSessionCipher;
use App\Module\Auth\UI\Http\ConnectController;
use App\Module\Auth\UI\Http\ConnectPasswordPayload;
use App\Module\Auth\UI\Http\ConnectStartPayload;
use App\Module\Auth\UI\Http\ConnectVerifyPayload;
use App\Module\Auth\UI\Http\ImportController;
use App\Module\Auth\UI\Http\ImportPayload;
use App\Shared\Domain\OwnerProviderInterface;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Validator\Validation;
use Tests\Support\FakeHhAuthGateway;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryPendingLoginStore;
use Tests\Support\InMemoryRiskConsentRepository;
use Tests\Support\InMemorySendingPause;
use Tests\Unit\Module\Auth\InMemoryHhSessionRepository;

/**
 * Тесты контроллеров подключения hh.ru: форма запросов и ответов, правила проверки данных (TZ 10).
 * Обработчики настоящие, границы (hh.ru, хранилища) — заготовки.
 */
final class AuthControllersTest extends TestCase
{
    private const STORAGE_STATE = '{"cookies":[{"name":"hhtoken","value":"abc","domain":".hh.ru"}]}';

    private InMemoryHhSessionRepository $sessions;

    private InMemoryPendingLoginStore $pendingLogins;

    private InMemorySendingPause $pause;

    private SodiumSessionCipher $cipher;

    private InMemoryRiskConsentRepository $consents;

    /**
     * Готовит хранилища.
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
     * Запрос кода отвечает {status: code_sent}.
     *
     * @return void
     */
    public function testStartAnswersCodeSent(): void
    {
        $response = $this->connectController(AuthStartStatus::CodeSent)->start(new ConnectStartPayload(ContactType::Phone, '+79990000000'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'code_sent'], $this->decode($response));
    }

    /**
     * Капча и недоступность hh.ru — понятные ошибки с кодами 409 и 503.
     *
     * @return void
     */
    public function testStartMapsCaptchaAndUnavailable(): void
    {
        $captcha = $this->connectController(AuthStartStatus::Captcha)->start(new ConnectStartPayload(ContactType::Phone, '+79990000000'));
        $unavailable = $this->connectController(AuthStartStatus::Unavailable)->start(new ConnectStartPayload(ContactType::Phone, '+79990000000'));

        self::assertSame(409, $captcha->getStatusCode());
        self::assertSame('captcha_required', $this->errorCode($captcha));
        self::assertSame(503, $unavailable->getStatusCode());
        self::assertSame('hh_unavailable', $this->errorCode($unavailable));
    }

    /**
     * Верный код: {status: connected, expiresAt}; неверный — 422 invalid_code; без начатого входа — 409.
     *
     * @return void
     */
    public function testVerifyMapsOutcomes(): void
    {
        $this->pendingLogins->remember('owner-1', ContactType::Phone, '+79990000000', 'state');
        $connected = $this->connectController(verifyStatus: AuthVerifyStatus::Connected)->verify(new ConnectVerifyPayload('123456'));
        self::assertSame(['status' => 'connected', 'expiresAt' => '2027-01-15T00:00:00+00:00'], $this->decode($connected));

        $this->pendingLogins->remember('owner-1', ContactType::Phone, '+79990000000', 'state');
        $invalid = $this->connectController(verifyStatus: AuthVerifyStatus::InvalidCode)->verify(new ConnectVerifyPayload('000000'));
        self::assertSame(422, $invalid->getStatusCode());
        self::assertSame('invalid_code', $this->errorCode($invalid));

        $this->pendingLogins->forget('owner-1');
        $notStarted = $this->connectController()->verify(new ConnectVerifyPayload('123456'));
        self::assertSame(409, $notStarted->getStatusCode());
        self::assertSame('login_not_started', $this->errorCode($notStarted));
    }

    /**
     * Вход по паролю: подключено; нужен код (вход запоминается для /verify); неверный пароль 422; капча 409; недоступность 503.
     *
     * @return void
     */
    public function testPasswordLoginMapsOutcomes(): void
    {
        $payload = new ConnectPasswordPayload(ContactType::Phone, '+79990000000', 'secret-password');

        $connected = $this->connectController(passwordStatus: PasswordLoginStatus::Connected)->password($payload);
        self::assertSame(['status' => 'connected', 'expiresAt' => '2027-01-15T00:00:00+00:00'], $this->decode($connected));

        $codeRequired = $this->connectController(passwordStatus: PasswordLoginStatus::CodeRequired)->password($payload);
        self::assertSame(['status' => 'code_required'], $this->decode($codeRequired));
        self::assertSame('password-login-state', $this->pendingLogins->recall('owner-1')->loginState);

        $invalid = $this->connectController(passwordStatus: PasswordLoginStatus::InvalidCredentials)->password($payload);
        self::assertSame(422, $invalid->getStatusCode());
        self::assertSame('invalid_credentials', $this->errorCode($invalid));
        self::assertSame(409, $this->connectController(passwordStatus: PasswordLoginStatus::Captcha)->password($payload)->getStatusCode());
        self::assertSame(503, $this->connectController(passwordStatus: PasswordLoginStatus::Unavailable)->password($payload)->getStatusCode());
    }

    /**
     * Статус и отключение: до подключения не подключён; после подключения — тип контакта; отключение сообщает «disconnected».
     *
     * @return void
     */
    public function testStatusAndDisconnect(): void
    {
        $controller = $this->connectController();
        self::assertSame(['connected' => false, 'contactType' => null, 'connectionMethod' => null, 'expiresAt' => null], $this->decode($controller->status()));

        $this->pendingLogins->remember('owner-1', ContactType::Email, 'me@example.com', 'state');
        $controller->verify(new ConnectVerifyPayload('123456'));
        self::assertSame(['connected' => true, 'contactType' => 'email', 'connectionMethod' => 'code', 'expiresAt' => '2027-01-15T00:00:00+00:00'], $this->decode($controller->status()));

        self::assertSame(['status' => 'disconnected'], $this->decode($controller->disconnect()));
        self::assertFalse($this->decode($controller->status())['connected']);
    }

    /**
     * Импорт: успех, неверная форма (422), отказ hh.ru (422), недоступность (503).
     *
     * @return void
     */
    public function testImportMapsOutcomes(): void
    {
        self::assertSame(['status' => 'connected'], $this->decode($this->importController(SessionCheckOutcome::Valid)(new ImportPayload(self::STORAGE_STATE))));

        $invalid = $this->importController(SessionCheckOutcome::Valid)(new ImportPayload('мусор'));
        self::assertSame('invalid_storage_state', $this->errorCode($invalid));
        self::assertSame(422, $invalid->getStatusCode());

        $rejected = $this->importController(SessionCheckOutcome::Expired)(new ImportPayload(self::STORAGE_STATE));
        self::assertSame('session_rejected', $this->errorCode($rejected));

        $unavailable = $this->importController(SessionCheckOutcome::Unavailable)(new ImportPayload(self::STORAGE_STATE));
        self::assertSame(503, $unavailable->getStatusCode());
    }

    /**
     * Без согласия с риском запросы подключения отвечают 422 consent_required.
     *
     * @return void
     */
    public function testConsentRequiredIsReported(): void
    {
        $this->consents->given = false;

        $start = $this->connectController()->start(new ConnectStartPayload(ContactType::Phone, '+79990000000'));
        $import = $this->importController(SessionCheckOutcome::Valid)(new ImportPayload(self::STORAGE_STATE));

        self::assertSame(422, $start->getStatusCode());
        self::assertSame('consent_required', $this->errorCode($start));
        self::assertSame('consent_required', $this->errorCode($import));
    }

    /**
     * Описание проверки в Payload: пустые и неверные значения дают нарушения.
     *
     * @return iterable<string, array{object, bool}>
     */
    public static function payloadsWithExpectedValidity(): iterable
    {
        yield 'телефон нормальный' => [new ConnectStartPayload(ContactType::Phone, '+79990000000'), true];
        yield 'контакт пустой' => [new ConnectStartPayload(ContactType::Phone, ''), false];
        yield 'контакт слишком длинный' => [new ConnectStartPayload(ContactType::Email, str_repeat('a', 256)), false];
        yield 'вход по паролю нормальный' => [new ConnectPasswordPayload(ContactType::Email, 'a@b.c', 'secret'), true];
        yield 'пароль пустой' => [new ConnectPasswordPayload(ContactType::Email, 'a@b.c', ''), false];
        yield 'пароль слишком длинный' => [new ConnectPasswordPayload(ContactType::Email, 'a@b.c', str_repeat('p', 256)), false];
        yield 'код из шести цифр' => [new ConnectVerifyPayload('123456'), true];
        yield 'код с буквами' => [new ConnectVerifyPayload('12ab56'), false];
        yield 'код слишком короткий' => [new ConnectVerifyPayload('123'), false];
        yield 'код пустой' => [new ConnectVerifyPayload(''), false];
        yield 'данные браузера есть' => [new ImportPayload('{"cookies":[]}'), true];
        yield 'данные браузера пустые' => [new ImportPayload(''), false];
    }

    /**
     * Проверка данных описана атрибутами самого объекта запроса, а не вручную в контроллере (Приложение Б, п. 8).
     *
     * @param object $payload Объект запроса
     * @param bool $expectedValid Ожидается ли отсутствие нарушений
     * @return void
     */
    #[DataProvider('payloadsWithExpectedValidity')]
    public function testPayloadValidationRules(object $payload, bool $expectedValid): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertSame($expectedValid, count($validator->validate($payload)) === 0);
    }

    /**
     * Собирает контроллер подключения с настоящими обработчиками и заготовками границ.
     *
     * @param AuthStartStatus $startStatus Исход начала входа
     * @param AuthVerifyStatus $verifyStatus Исход подтверждения кода
     * @param PasswordLoginStatus $passwordStatus Исход входа по паролю
     * @return ConnectController Контроллер
     */
    private function connectController(
        AuthStartStatus $startStatus = AuthStartStatus::CodeSent,
        AuthVerifyStatus $verifyStatus = AuthVerifyStatus::Connected,
        PasswordLoginStatus $passwordStatus = PasswordLoginStatus::Connected,
    ): ConnectController
    {
        $gateway = $this->gateway($startStatus, $verifyStatus, SessionCheckOutcome::Valid, $passwordStatus);

        return new ConnectController(
            $this->owner(),
            new StartHhLoginHandler($gateway, $this->pendingLogins, new RiskConsentGuard($this->consents)),
            new VerifyHhLoginHandler($gateway, $this->pendingLogins, $this->connector()),
            new LoginWithPasswordHandler($gateway, $this->pendingLogins, new RiskConsentGuard($this->consents), $this->connector()),
            new DisconnectHhHandler($this->sessions, $this->pause),
            new HhConnectionStatusQueryHandler($this->sessions),
        );
    }

    /**
     * Собирает контроллер импорта.
     *
     * @param SessionCheckOutcome $probe Исход пробного запроса к hh.ru
     * @return ImportController Контроллер
     */
    private function importController(SessionCheckOutcome $probe): ImportController
    {
        $gateway = $this->gateway(AuthStartStatus::CodeSent, AuthVerifyStatus::Connected, $probe);

        return new ImportController($this->owner(), new ImportHhSessionHandler($gateway, new RiskConsentGuard($this->consents), $this->connector()));
    }

    /**
     * Заготовка входа в hh.ru.
     *
     * @param AuthStartStatus $startStatus Исход начала входа
     * @param AuthVerifyStatus $verifyStatus Исход подтверждения
     * @param SessionCheckOutcome $probe Исход пробного запроса
     * @return FakeHhAuthGateway Заготовка
     */
    private function gateway(AuthStartStatus $startStatus, AuthVerifyStatus $verifyStatus, SessionCheckOutcome $probe, PasswordLoginStatus $passwordStatus = PasswordLoginStatus::Unavailable): FakeHhAuthGateway
    {
        return new FakeHhAuthGateway(
            new AuthStartOutcome($startStatus, 'state'),
            new AuthVerifyOutcome($verifyStatus, self::STORAGE_STATE, new DateTimeImmutable('2027-01-15T00:00:00+00:00')),
            $probe,
            new PasswordLoginOutcome($passwordStatus, self::STORAGE_STATE, new DateTimeImmutable('2027-01-15T00:00:00+00:00'), 'password-login-state'),
        );
    }

    /**
     * Владелец для тестов: фиксированный номер.
     *
     * @return OwnerProviderInterface Владелец
     */
    private function owner(): OwnerProviderInterface
    {
        return new class implements OwnerProviderInterface {
            /**
             * Номер владельца.
             *
             * @return string UUID-подобная строка
             */
            #[\Override]
            public function ownerId(): string
            {
                return 'owner-1';
            }
        };
    }

    /**
     * Разбирает JSON-ответ.
     *
     * @param JsonResponse $response Ответ
     * @return array<string, mixed> Тело ответа
     */
    private function decode(JsonResponse $response): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }

    /**
     * Код ошибки из ответа единой формы.
     *
     * @param JsonResponse $response Ответ с ошибкой
     * @return string Код ошибки
     */
    private function errorCode(JsonResponse $response): string
    {
        $error = $this->decode($response)['error'] ?? null;
        self::assertIsArray($error);
        self::assertIsString($error['code'] ?? null);

        return $error['code'];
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
