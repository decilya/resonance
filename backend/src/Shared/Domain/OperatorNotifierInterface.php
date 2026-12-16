<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Срочное уведомление владельцу (в первой версии — Telegram): о застрявших событиях,
 * протухших процессах, разлогине hh.ru.
 */
interface OperatorNotifierInterface
{
    /**
     * Отправляет владельцу сообщение.
     *
     * @param string $message Текст уведомления
     * @return void
     */
    public function notify(string $message): void;
}
