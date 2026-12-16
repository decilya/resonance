<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Общая пауза отправки откликов: ставится при проверке на робота или устаревшем входе
 * и действует, пока владелец не переподключит hh.ru (TZ 8.1.3, 13).
 */
interface SendingPauseInterface
{
    /**
     * Ставит отправку на паузу.
     *
     * @param string $reason Причина паузы для владельца и состояния помощника
     * @return void
     */
    public function pause(string $reason): void;

    /**
     * Снимает паузу.
     *
     * @return void
     */
    public function resume(): void;

    /**
     * Стоит ли отправка на паузе.
     *
     * @return bool true, если отправка приостановлена
     */
    public function isPaused(): bool;

    /**
     * Причина действующей паузы.
     *
     * @return string Причина; пустая строка, если паузы нет
     */
    public function reason(): string;
}
