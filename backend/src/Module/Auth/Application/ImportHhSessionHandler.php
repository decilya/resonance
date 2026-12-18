<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\BrowserStorageState;
use App\Module\Auth\Domain\HhSession;
use InvalidArgumentException;

/**
 * Подключает hh.ru вставленными данными браузера, когда автоматический вход упирается в проверку на робота:
 * проверяет форму, делает пробный запрос к hh.ru, шифрует и сохраняет (TZ 8.2).
 */
final class ImportHhSessionHandler
{
    /**
     * @param HhAuthGatewayInterface $gateway Вход в hh.ru (для пробного запроса)
     * @param RiskConsentGuard $consentGuard Согласие с риском при первом подключении
     * @param HhSessionConnector $connector Сохранение подключения
     */
    public function __construct(
        private readonly HhAuthGatewayInterface $gateway,
        private readonly RiskConsentGuard $consentGuard,
        private readonly HhSessionConnector $connector,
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

        $this->connector->connect($command->userId, HhSession::IMPORT_CONTACT_TYPE, HhSession::IMPORT_CONTACT_VALUE, $storageState->json);

        return new ImportHhSessionResult(ImportHhSessionStatus::Connected);
    }
}
