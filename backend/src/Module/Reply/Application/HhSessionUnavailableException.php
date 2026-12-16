<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use RuntimeException;

/**
 * Данных входа в hh.ru нет или их не удалось расшифровать: владелец не подключён либо ключ шифрования утерян.
 * Отправка и опрос переписки останавливаются до переподключения.
 */
final class HhSessionUnavailableException extends RuntimeException
{
}
