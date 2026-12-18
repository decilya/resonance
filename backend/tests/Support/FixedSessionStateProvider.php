<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\HhSessionUnavailableException;

/**
 * Данные входа для тестов: заданное состояние браузера либо «вход не подключён».
 */
final class FixedSessionStateProvider implements HhSessionStateProviderInterface
{
    /**
     * @param string|null $storageState Состояние браузера; null — владелец не подключён
     */
    public function __construct(private readonly ?string $storageState)
    {
    }

    /**
     * Отдаёт состояние либо сообщает, что входа нет.
     *
     * @param string $userId Владелец
     * @return string Данные браузера
     * @throws HhSessionUnavailableException Если вход не подключён
     */
    #[\Override]
    public function storageStateFor(string $userId): string
    {
        return $this->storageState ?? throw new HhSessionUnavailableException('не подключён');
    }
}
