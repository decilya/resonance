<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Итог синхронизации резюме с hh.ru.
 */
enum SyncResumesStatus
{
    /** Резюме обновлены. */
    case Synced;

    /** hh.ru не подключён или ключ шифрования утерян. */
    case NotConnected;

    /** Данные входа устарели. */
    case AuthExpired;

    /** hh.ru показал проверку на робота. */
    case Captcha;

    /** Процесс или hh.ru недоступны. */
    case Unavailable;
}
