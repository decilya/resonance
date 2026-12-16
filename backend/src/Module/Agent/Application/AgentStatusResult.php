<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

use DateTimeImmutable;

/**
 * Состояние помощника для интерфейса (TZ 8.10.2).
 */
final class AgentStatusResult
{
    /**
     * @param bool $running Работает ли помощник
     * @param DateTimeImmutable|null $lastCycleAt Когда был последний цикл; null — циклов ещё не было
     * @param int $sentToday Откликов отправлено сегодня
     * @param list<ConsumerLag> $consumerLags Отставание по группам получателей
     * @param list<DeadLetterSize> $deadLetters Размеры очередей необработанных
     * @param list<HeartbeatStatus> $heartbeats Сердцебиения процессов с признаком протухания
     * @param int $outboxBacklog Отставание публикации исходящих событий (строк, без припаркованных)
     * @param int $parkedOutboxEvents Припаркованные исходящие события: исчерпали попытки, ждут ручного разбора (app:outbox:requeue-parked)
     * @param bool $sendingPaused Стоит ли отправка откликов на паузе
     * @param string $sendingPauseReason Причина паузы; пусто, если паузы нет
     * @param list<string> $alerts Тревоги: превышены пороги отставания, очереди необработанных, протухшие процессы
     */
    public function __construct(
        public readonly bool $running,
        public readonly ?DateTimeImmutable $lastCycleAt,
        public readonly int $sentToday,
        public readonly array $consumerLags,
        public readonly array $deadLetters,
        public readonly array $heartbeats,
        public readonly int $outboxBacklog,
        public readonly int $parkedOutboxEvents,
        public readonly bool $sendingPaused,
        public readonly string $sendingPauseReason,
        public readonly array $alerts,
    ) {
    }
}
