<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\BrowserStorageState;
use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\HhSessionRepositoryInterface;
use App\Module\Auth\Domain\SessionCipherInterface;
use App\Shared\Domain\SendingPauseInterface;
use App\Shared\Domain\TransactionRunnerInterface;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

/**
 * Подключает hh.ru вставленными данными браузера, когда автоматический вход упирается в проверку на робота:
 * проверяет форму, делает пробный запрос к hh.ru, шифрует и сохраняет (TZ 8.2).
 */
final class ImportHhSessionHandler
{
    /**
     * @param HhAuthGatewayInterface $gateway Вход в hh.ru (для пробного запроса)
     * @param SessionCipherInterface $cipher Шифратор текущей версии ключа
     * @param HhSessionRepositoryInterface $sessions Хранилище сессий
     * @param SendingPauseInterface $sendingPause Пауза отправки
     * @param TransactionRunnerInterface $transactions Граница транзакции
     * @param RiskConsentGuard $consentGuard Согласие с риском при первом подключении
     */
    public function __construct(
        private readonly HhAuthGatewayInterface $gateway,
        private readonly SessionCipherInterface $cipher,
        private readonly HhSessionRepositoryInterface $sessions,
        private readonly SendingPauseInterface $sendingPause,
        private readonly TransactionRunnerInterface $transactions,
        private readonly RiskConsentGuard $consentGuard,
    ) {
    }

    /**
     * Проверяет, шифрует и сохраняет вставленные данные.
     *
     * @param ImportHhSessionCommand $command Владелец и данные браузера
     * @return ImportHhSessionResult Подключено, неверная форма, вход не работает или недоступно
     */
    public function importSession(ImportHhSessionCommand $command): ImportHhSessionResult
    {
        if (!$this->consentGuard->isSatisfied($command->userId, $command->riskAccepted)) {
            return new ImportHhSessionResult(ImportHhSessionStatus::ConsentRequired);
        }

        try {
            $storageState = BrowserStorageState::fromJson($command->storageStateJson);
        } catch (InvalidArgumentException) {
            return new ImportHhSessionResult(ImportHhSessionStatus::InvalidFormat);
        }

        $probe = $this->gateway->checkSession($storageState->json);
        if ($probe === SessionCheckOutcome::Expired) {
            return new ImportHhSessionResult(ImportHhSessionStatus::SessionRejected);
        }
        if ($probe === SessionCheckOutcome::Unavailable) {
            return new ImportHhSessionResult(ImportHhSessionStatus::Unavailable);
        }

        $session = new HhSession(
            Uuid::v7()->toRfc4122(),
            $command->userId,
            $this->cipher->encrypt($storageState->json),
            HhSession::IMPORT_CONTACT_TYPE,
            HhSession::IMPORT_CONTACT_VALUE,
        );
        $this->transactions->run(function () use ($session): void {
            $this->sessions->deleteByUserId($session->userId);
            $this->sessions->save($session);
        });
        $this->sendingPause->resume();

        return new ImportHhSessionResult(ImportHhSessionStatus::Connected);
    }
}
