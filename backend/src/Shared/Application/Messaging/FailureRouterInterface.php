<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Отправка сообщений с неудачами: на повтор с паузой и в очередь необработанных (TZ 5.4).
 */
interface FailureRouterInterface
{
    /**
     * Записывает сообщение в топик повторов с заголовками попытки, времени и ошибки.
     *
     * @param InboundMessage $message Сообщение, которое нужно повторить
     * @param int $nextAttempt Номер следующей попытки
     * @param int $delaySeconds Пауза до следующей попытки
     * @param string $reason Причина повтора
     * @return void
     */
    public function publishRetry(InboundMessage $message, int $nextAttempt, int $delaySeconds, string $reason): void;

    /**
     * Записывает сообщение в очередь необработанных вместе с историей попыток.
     *
     * @param InboundMessage $message Сообщение, которое не удалось обработать
     * @param string $reason Причина
     * @return string Топик очереди необработанных; пустая строка, если для исходного топика очереди нет
     */
    public function publishDeadLetter(InboundMessage $message, string $reason): string;
}
