<?php

declare(strict_types=1);

namespace App\Module\Reply\Domain;

use DateTimeImmutable;

/**
 * Хранилище откликов для отправки и смены состояний.
 */
interface ReplyRepositoryInterface
{
    /**
     * Загружает отклик для отправки.
     *
     * @param string $replyId UUID отклика
     * @return ReplyToSend Отклик с данными вакансии и резюме
     * @throws \OutOfBoundsException Если отклика нет
     */
    public function getToSend(string $replyId): ReplyToSend;

    /**
     * Помечает отклик отправленным. Не затрагивает уже отправленные и дальше обработанные отклики.
     *
     * @param string $replyId UUID отклика
     * @param string|null $negotiationId Номер переписки на hh.ru; null, если процесс его не сообщил
     * @param DateTimeImmutable $sentAt Момент отправки
     * @return void
     */
    public function markSent(string $replyId, ?string $negotiationId, DateTimeImmutable $sentAt): void;

    /**
     * Меняет состояние отклика, ещё не отправленного (в очереди, предел или ошибка).
     *
     * @param string $replyId UUID отклика
     * @param ReplyStatus $status Новое состояние
     * @param string $errorMessage Текст ошибки; пустая строка, если ошибки нет
     * @return void
     */
    public function markStatus(string $replyId, ReplyStatus $status, string $errorMessage): void;

    /**
     * Переводит отклик в состояние «предел» с причиной и моментом, до которого ждать.
     *
     * @param string $replyId UUID отклика
     * @param LimitReason $reason Чей предел исчерпан
     * @param DateTimeImmutable $until Когда имеет смысл попробовать снова
     * @return void
     */
    public function markLimited(string $replyId, LimitReason $reason, DateTimeImmutable $until): void;

    /**
     * Откладывает отправку всех откликов владельца в очереди не раньше указанного момента.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $availableAt Момент, раньше которого отправлять нельзя
     * @return void
     */
    public function delayQueuedUntil(string $userId, DateTimeImmutable $availableAt): void;

    /**
     * Возвращает отклик в очередь для ручного повтора: только из состояний «ошибка» и «предел».
     * Отклик в другом состоянии не меняется.
     *
     * @param string $replyId UUID отклика
     * @return void
     */
    public function requeue(string $replyId): void;
}
