<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use App\Shared\Domain\OperatorNotifierInterface;
use Psr\Log\LoggerInterface;

/**
 * Уведомитель по умолчанию: пишет критическую запись в журнал.
 *
 * Используется, пока не подключён Telegram-уведомитель (модуль Message),
 * чтобы ни одно срочное событие не терялось молча.
 */
final class LoggingOperatorNotifier implements OperatorNotifierInterface
{
    /**
     * @param LoggerInterface $logger Журнал
     */
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * Пишет уведомление в журнал с уровнем critical.
     *
     * @param string $message Текст уведомления
     * @return void
     */
    public function notify(string $message): void
    {
        $this->logger->critical($message);
    }
}
