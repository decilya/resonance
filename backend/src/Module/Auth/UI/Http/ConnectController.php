<?php

declare(strict_types=1);

namespace App\Module\Auth\UI\Http;

use App\Module\Auth\Application\DisconnectHhCommand;
use App\Module\Auth\Application\DisconnectHhHandler;
use App\Module\Auth\Application\HhConnectionStatusQuery;
use App\Module\Auth\Application\HhConnectionStatusQueryHandler;
use App\Module\Auth\Application\LoginWithPasswordCommand;
use App\Module\Auth\Application\LoginWithPasswordHandler;
use App\Module\Auth\Application\LoginWithPasswordStatus;
use App\Module\Auth\Application\StartHhLoginCommand;
use App\Module\Auth\Application\StartHhLoginHandler;
use App\Module\Auth\Application\StartHhLoginStatus;
use App\Module\Auth\Application\VerifyHhLoginCommand;
use App\Module\Auth\Application\VerifyHhLoginHandler;
use App\Module\Auth\Application\VerifyHhLoginStatus;
use App\Shared\Domain\OwnerProviderInterface;
use App\Shared\UI\Http\ApiErrorResponse;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Подключение hh.ru: вход по коду, отключение, состояние (TZ 10, «Подключение hh.ru»).
 * Тонкий слой: данные уже проверены описанием в Payload, контроллер превращает их в задание
 * для обработчика и исход обработчика — в ответ.
 */
final class ConnectController
{
    private const CONSENT_REQUIRED_MESSAGE = 'Нужно согласие: соглашение hh.ru запрещает массовые отклики, риск блокировки аккаунта на вас';

    private const CAPTCHA_MESSAGE = 'hh.ru показал проверку на робота: подключитесь вручную вставкой данных браузера';

    private const UNAVAILABLE_MESSAGE = 'Не удалось связаться с hh.ru, попробуйте позже';

    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param StartHhLoginHandler $startLoginHandler Начало входа
     * @param LoginWithPasswordHandler $passwordLoginHandler Вход по логину и паролю
     * @param VerifyHhLoginHandler $verifyLoginHandler Подтверждение кода
     * @param DisconnectHhHandler $disconnectHandler Отключение
     * @param HhConnectionStatusQueryHandler $connectionStatusHandler Состояние подключения
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly StartHhLoginHandler $startLoginHandler,
        private readonly VerifyHhLoginHandler $verifyLoginHandler,
        private readonly LoginWithPasswordHandler $passwordLoginHandler,
        private readonly DisconnectHhHandler $disconnectHandler,
        private readonly HhConnectionStatusQueryHandler $connectionStatusHandler,
    ) {
    }

    /**
     * POST /hh/connect/start — запрашивает код входа.
     *
     * @param ConnectStartPayload $payload Контакт владельца
     * @return JsonResponse (status: "code_sent") либо ошибка капчи или недоступности
     */
    #[Route('/api/v1/hh/connect/start', name: 'api_hh_connect_start', methods: ['POST'])]
    public function start(#[MapRequestPayload] ConnectStartPayload $payload): JsonResponse
    {
        $startOutcome = $this->startLoginHandler->startLogin(new StartHhLoginCommand($this->owner->ownerId(), $payload->contactType, $payload->contactValue, $payload->acceptRisk));

        return match ($startOutcome->status) {
            StartHhLoginStatus::ConsentRequired => ApiErrorResponse::create(422, 'consent_required', self::CONSENT_REQUIRED_MESSAGE),
            StartHhLoginStatus::CodeSent => new JsonResponse(['status' => 'code_sent']),
            StartHhLoginStatus::Captcha => ApiErrorResponse::create(409, 'captcha_required', self::CAPTCHA_MESSAGE),
            StartHhLoginStatus::Unavailable => ApiErrorResponse::create(503, 'hh_unavailable', self::UNAVAILABLE_MESSAGE),
        };
    }

    /**
     * POST /hh/connect/verify — подтверждает код и подключает hh.ru.
     *
     * @param ConnectVerifyPayload $payload Код из сообщения hh.ru
     * @return JsonResponse (status: "connected", expiresAt) либо ошибка (invalid_code — 422)
     */
    #[Route('/api/v1/hh/connect/verify', name: 'api_hh_connect_verify', methods: ['POST'])]
    public function verify(#[MapRequestPayload] ConnectVerifyPayload $payload): JsonResponse
    {
        $verifyOutcome = $this->verifyLoginHandler->verifyLogin(new VerifyHhLoginCommand($this->owner->ownerId(), $payload->code));

        return match ($verifyOutcome->status) {
            VerifyHhLoginStatus::Connected => new JsonResponse(['status' => 'connected', 'expiresAt' => $verifyOutcome->expiresAt?->format(DateTimeInterface::ATOM)]),
            VerifyHhLoginStatus::InvalidCode => ApiErrorResponse::create(422, 'invalid_code', 'Неверный код, попробуйте ещё раз'),
            VerifyHhLoginStatus::NoPendingLogin => ApiErrorResponse::create(409, 'login_not_started', 'Сначала запросите код: вход не начат или время ожидания истекло'),
            VerifyHhLoginStatus::Captcha => ApiErrorResponse::create(409, 'captcha_required', self::CAPTCHA_MESSAGE),
            VerifyHhLoginStatus::Unavailable => ApiErrorResponse::create(503, 'hh_unavailable', self::UNAVAILABLE_MESSAGE),
        };
    }

    /**
     * Входит по логину и паролю: второй способ входа. Пароль не сохраняется. Если hh.ru просит ещё и код,
     * ответ «code_required», и вход заканчивается через /connect/verify.
     *
     * @param ConnectPasswordPayload $payload Логин, пароль и согласие с риском
     * @return JsonResponse Статус подключения либо ошибка
     */
    #[Route('/api/v1/hh/connect/password', name: 'api_hh_connect_password', methods: ['POST'])]
    public function password(#[MapRequestPayload] ConnectPasswordPayload $payload): JsonResponse
    {
        $loginResult = $this->passwordLoginHandler->loginWithPassword(
            new LoginWithPasswordCommand($this->owner->ownerId(), $payload->contactType, $payload->contactValue, $payload->password, $payload->acceptRisk),
        );

        return match ($loginResult->status) {
            LoginWithPasswordStatus::Connected => new JsonResponse(['status' => 'connected', 'expiresAt' => $loginResult->expiresAt?->format(DateTimeInterface::ATOM)]),
            LoginWithPasswordStatus::CodeRequired => new JsonResponse(['status' => 'code_required']),
            LoginWithPasswordStatus::ConsentRequired => ApiErrorResponse::create(422, 'consent_required', self::CONSENT_REQUIRED_MESSAGE),
            LoginWithPasswordStatus::InvalidCredentials => ApiErrorResponse::create(422, 'invalid_credentials', 'Логин или пароль не приняты'),
            LoginWithPasswordStatus::Captcha => ApiErrorResponse::create(409, 'captcha_required', self::CAPTCHA_MESSAGE),
            LoginWithPasswordStatus::Unavailable => ApiErrorResponse::create(503, 'hh_unavailable', self::UNAVAILABLE_MESSAGE),
        };
    }

    /**
     * POST /hh/disconnect — отключает hh.ru.
     *
     * @return JsonResponse (status: "disconnected")
     */
    #[Route('/api/v1/hh/disconnect', name: 'api_hh_disconnect', methods: ['POST'])]
    public function disconnect(): JsonResponse
    {
        $this->disconnectHandler->disconnect(new DisconnectHhCommand($this->owner->ownerId()));

        return new JsonResponse(['status' => 'disconnected']);
    }

    /**
     * GET /hh/status — состояние подключения.
     *
     * @return JsonResponse (connected, contactType, expiresAt)
     */
    #[Route('/api/v1/hh/status', name: 'api_hh_status', methods: ['GET'])]
    public function status(): JsonResponse
    {
        $connection = $this->connectionStatusHandler->getStatus(new HhConnectionStatusQuery($this->owner->ownerId()));

        return new JsonResponse([
            'connected' => $connection->connected,
            'contactType' => $connection->contactType,
            'connectionMethod' => $connection->connectionMethod?->value,
            'expiresAt' => $connection->expiresAt?->format(DateTimeInterface::ATOM),
        ]);
    }
}
