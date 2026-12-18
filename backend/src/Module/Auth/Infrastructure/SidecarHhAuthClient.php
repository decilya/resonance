<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Application\AuthStartOutcome;
use App\Module\Auth\Application\AuthStartStatus;
use App\Module\Auth\Application\AuthVerifyOutcome;
use App\Module\Auth\Application\AuthVerifyStatus;
use App\Module\Auth\Application\HhAuthGatewayInterface;
use App\Module\Auth\Application\PasswordLoginOutcome;
use App\Module\Auth\Application\PasswordLoginStatus;
use App\Module\Auth\Application\SessionCheckOutcome;
use App\Module\Auth\Domain\ContactType;
use App\Shared\Domain\CircuitBreakerInterface;
use DateTimeImmutable;
use JsonException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Клиент входа во вспомогательном браузерном процессе (TZ 13).
 *
 * Контракт (схема — docs/schemas/sidecar/auth.schema.json):
 *  POST /auth/start  {contactType, contactValue}                       -> {status: code_sent|captcha|error, loginState}
 *  POST /auth/verify {contactType, contactValue, loginState, code}     -> {status: connected|invalid_code|captcha|error, storageState, expiresAt}
 *  POST /auth/check  {storageState}                                    -> {status: ok|auth_expired|error}
 * Код передаётся только в теле запроса и нигде не сохраняется.
 */
final class SidecarHhAuthClient implements HhAuthGatewayInterface
{
    /** Имя источника в предохранителе (общий для всех обращений к процессу). */
    private const BREAKER_SERVICE = 'playwright-sidecar';

    /** Таймаут входа, секунд (TZ 13). */
    private const LOGIN_TIMEOUT_SECONDS = 60;

    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param CircuitBreakerInterface $circuitBreaker Предохранитель процесса
     * @param string $sidecarBaseUrl Адрес процесса
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CircuitBreakerInterface $circuitBreaker,
        private readonly string $sidecarBaseUrl,
    ) {
    }

    /**
     * Запрашивает код входа.
     *
     * @param ContactType $contactType Телефон или почта
     * @param string $contactValue Значение контакта
     * @return AuthStartOutcome Исход
     */
    #[\Override]
    public function requestCode(ContactType $contactType, string $contactValue): AuthStartOutcome
    {
        $answer = $this->post('/auth/start', ['contactType' => $contactType->value, 'contactValue' => $contactValue]);
        $loginState = is_string($answer['loginState'] ?? null) ? $answer['loginState'] : '';

        return match ($answer['status'] ?? null) {
            'code_sent' => new AuthStartOutcome(AuthStartStatus::CodeSent, $loginState),
            'captcha' => new AuthStartOutcome(AuthStartStatus::Captcha, ''),
            default => new AuthStartOutcome(AuthStartStatus::Unavailable, ''),
        };
    }

    /**
     * Вводит код и завершает вход.
     *
     * @param ContactType $contactType Телефон или почта
     * @param string $contactValue Значение контакта
     * @param string $loginState Состояние входа
     * @param string $code Код из сообщения hh.ru
     * @return AuthVerifyOutcome Исход и данные браузера
     */
    #[\Override]
    public function submitCode(ContactType $contactType, string $contactValue, string $loginState, #[\SensitiveParameter] string $code): AuthVerifyOutcome
    {
        $answer = $this->post('/auth/verify', [
            'contactType' => $contactType->value,
            'contactValue' => $contactValue,
            'loginState' => $loginState,
            'code' => $code,
        ]);

        $status = match ($answer['status'] ?? null) {
            'connected' => AuthVerifyStatus::Connected,
            'invalid_code' => AuthVerifyStatus::InvalidCode,
            'captcha' => AuthVerifyStatus::Captcha,
            default => AuthVerifyStatus::Unavailable,
        };
        $storageState = $answer['storageState'] ?? null;
        if ($status === AuthVerifyStatus::Connected && !is_string($storageState)) {
            // «Подключено» без данных браузера бесполезно: считаем сбоем процесса.
            return new AuthVerifyOutcome(AuthVerifyStatus::Unavailable, '', null);
        }
        $expiresAt = $answer['expiresAt'] ?? null;

        return new AuthVerifyOutcome(
            $status,
            is_string($storageState) ? $storageState : '',
            is_string($expiresAt) ? new DateTimeImmutable($expiresAt) : null,
        );
    }

    /**
     * Входит по логину и паролю через браузерный процесс (POST /auth/login).
     *
     * @param ContactType $contactType Способ входа
     * @param string $contactValue Телефон или почта
     * @param string $password Пароль
     * @return PasswordLoginOutcome Исход входа
     */
    #[\Override]
    public function loginWithPassword(ContactType $contactType, string $contactValue, #[\SensitiveParameter] string $password): PasswordLoginOutcome
    {
        $answer = $this->post('/auth/login', ['contactType' => $contactType->value, 'contactValue' => $contactValue, 'password' => $password]);
        $storageState = $answer['storageState'] ?? null;
        $loginState = $answer['loginState'] ?? null;
        $expiresAt = $answer['expiresAt'] ?? null;

        return match ($answer['status'] ?? null) {
            // «Подключено» без данных браузера бесполезно: считаем сбоем процесса.
            'connected' => is_string($storageState)
                ? new PasswordLoginOutcome(PasswordLoginStatus::Connected, $storageState, is_string($expiresAt) ? new DateTimeImmutable($expiresAt) : null)
                : new PasswordLoginOutcome(PasswordLoginStatus::Unavailable),
            'code_required' => is_string($loginState)
                ? new PasswordLoginOutcome(PasswordLoginStatus::CodeRequired, loginState: $loginState)
                : new PasswordLoginOutcome(PasswordLoginStatus::Unavailable),
            'invalid_credentials' => new PasswordLoginOutcome(PasswordLoginStatus::InvalidCredentials),
            'captcha' => new PasswordLoginOutcome(PasswordLoginStatus::Captcha),
            default => new PasswordLoginOutcome(PasswordLoginStatus::Unavailable),
        };
    }

    /**
     * Делает пробный запрос к hh.ru с данными входа.
     *
     * @param string $storageState Состояние браузера
     * @return SessionCheckOutcome Работает ли вход
     */
    #[\Override]
    public function checkSession(#[\SensitiveParameter] string $storageState): SessionCheckOutcome
    {
        $answer = $this->post('/auth/check', ['storageState' => $storageState]);

        return match ($answer['status'] ?? null) {
            'ok' => SessionCheckOutcome::Valid,
            'auth_expired' => SessionCheckOutcome::Expired,
            default => SessionCheckOutcome::Unavailable,
        };
    }

    /**
     * Отправляет запрос процессу. Сбой сети и ответ 5xx возвращаются пустым ответом (статус «недоступно»).
     *
     * @param string $path Путь метода процесса
     * @param array<string, string> $body Тело запроса
     * @return array<string, mixed> Разобранный JSON-ответ; пустой массив при сбое
     */
    private function post(string $path, array $body): array
    {
        if (!$this->circuitBreaker->allows(self::BREAKER_SERVICE)) {
            return [];
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->sidecarBaseUrl, '/') . $path, [
                'json' => $body,
                'timeout' => self::LOGIN_TIMEOUT_SECONDS,
            ]);
            if ($response->getStatusCode() >= 500) {
                $this->circuitBreaker->recordFailure(self::BREAKER_SERVICE);

                return [];
            }
            /** @var array<string, mixed> $answer */
            $answer = $response->toArray(false);
        } catch (TransportException | JsonException) {
            $this->circuitBreaker->recordFailure(self::BREAKER_SERVICE);

            return [];
        }
        $this->circuitBreaker->recordSuccess(self::BREAKER_SERVICE);

        return $answer;
    }
}
