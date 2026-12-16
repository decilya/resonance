<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Открытый интерфейс модуля входа (Auth) для откликов: расшифрованное состояние браузера владельца.
 */
interface HhSessionStateProviderInterface
{
    /**
     * Возвращает расшифрованное состояние браузера владельца.
     *
     * @param string $userId UUID владельца
     * @return string Состояние браузера (JSON cookies)
     * @throws HhSessionUnavailableException Если сессии нет или её не удалось расшифровать
     */
    public function storageStateFor(string $userId): string;
}
