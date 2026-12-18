<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\HhSessionRepositoryInterface;
use App\Module\Auth\Domain\SessionCipherInterface;
use App\Shared\Domain\SendingPauseInterface;
use App\Shared\Domain\TransactionRunnerInterface;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Сохраняет подключение к hh.ru независимо от способа входа (по коду, по паролю, ручной импорт): данные браузера шифруются,
 * прежняя сессия заменяется одной транзакцией, а пауза отправки, наступившая из-за потери входа, снимается.
 */
final class HhSessionConnector
{
    /**
     * @param SessionCipherInterface $cipher Шифрование данных браузера
     * @param HhSessionRepositoryInterface $sessions Хранилище сессий
     * @param SendingPauseInterface $sendingPause Общая пауза отправки
     * @param TransactionRunnerInterface $transactions Граница транзакции
     */
    public function __construct(
        private readonly SessionCipherInterface $cipher,
        private readonly HhSessionRepositoryInterface $sessions,
        private readonly SendingPauseInterface $sendingPause,
        private readonly TransactionRunnerInterface $transactions,
    ) {
    }

    /**
     * Запоминает подключение владельца.
     *
     * @param string $userId UUID владельца
     * @param string $contactType Способ входа: phone, email или значение ручного импорта
     * @param string $contactValue Телефон, почта или значение ручного импорта
     * @param string $storageState Данные браузера (JSON cookies)
     * @param DateTimeImmutable|null $expiresAt Когда вход истекает; null — срок неизвестен
     * @return void
     */
    public function connect(string $userId, string $contactType, string $contactValue, #[\SensitiveParameter] string $storageState, ?DateTimeImmutable $expiresAt = null): void
    {
        $session = new HhSession(Uuid::v7()->toRfc4122(), $userId, $this->cipher->encrypt($storageState), $contactType, $contactValue, $expiresAt);
        $this->transactions->run(function () use ($session): void {
            $this->sessions->deleteByUserId($session->userId);
            $this->sessions->save($session);
        });
        $this->sendingPause->resume();
    }
}
