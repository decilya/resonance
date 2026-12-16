<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Reply\Domain\LimitReason;
use App\Module\Reply\Domain\ReplyRepositoryInterface;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Domain\ReplyToSend;
use DateTimeImmutable;
use OutOfBoundsException;

/**
 * Хранилище откликов в памяти для unit-тестов обработчика отправки.
 */
final class InMemoryReplyRepository implements ReplyRepositoryInterface
{
    /** @var array<string, ReplyToSend> Отклики по номеру */
    public array $replies = [];

    /** @var array<string, string> Номера переписки hh.ru по номеру отклика */
    public array $negotiationIds = [];

    /** @var array<string, string> Тексты ошибок по номеру отклика */
    public array $errorMessages = [];

    /** @var array<string, array{LimitReason, DateTimeImmutable}> Причина и срок предела по номеру отклика */
    public array $limits = [];

    /** @var array<string, DateTimeImmutable> Сдвиги доступности по владельцам */
    public array $delayedUntil = [];

    /**
     * Добавляет отклик для теста.
     *
     * @param ReplyToSend $reply Отклик
     * @return void
     */
    public function add(ReplyToSend $reply): void
    {
        $this->replies[$reply->replyId] = $reply;
    }

    /**
     * Читает отклик.
     *
     * @param string $replyId Номер отклика
     * @return ReplyToSend Отклик
     */
    #[\Override]
    public function getToSend(string $replyId): ReplyToSend
    {
        return $this->replies[$replyId] ?? throw new OutOfBoundsException('Отклик не найден');
    }

    /**
     * Помечает отклик отправленным.
     *
     * @param string $replyId Номер отклика
     * @param string|null $negotiationId Номер переписки hh.ru; null, если не сообщён
     * @param DateTimeImmutable $sentAt Момент отправки
     * @return void
     */
    #[\Override]
    public function markSent(string $replyId, ?string $negotiationId, DateTimeImmutable $sentAt): void
    {
        $this->setStatus($replyId, ReplyStatus::Sent);
        if ($negotiationId !== null) {
            $this->negotiationIds[$replyId] = $negotiationId;
        }
    }

    /**
     * Меняет состояние отклика.
     *
     * @param string $replyId Номер отклика
     * @param ReplyStatus $status Новое состояние
     * @param string $errorMessage Текст ошибки или пустая строка
     * @return void
     */
    #[\Override]
    public function markStatus(string $replyId, ReplyStatus $status, string $errorMessage): void
    {
        $this->setStatus($replyId, $status);
        if ($errorMessage !== '') {
            $this->errorMessages[$replyId] = $errorMessage;
        }
    }

    /**
     * Переводит отклик в «предел» и запоминает причину и срок.
     *
     * @param string $replyId Номер отклика
     * @param LimitReason $reason Причина
     * @param DateTimeImmutable $until Срок
     * @return void
     */
    #[\Override]
    public function markLimited(string $replyId, LimitReason $reason, DateTimeImmutable $until): void
    {
        $this->setStatus($replyId, ReplyStatus::Limit);
        $this->limits[$replyId] = [$reason, $until];
    }

    /**
     * Откладывает доступность откликов владельца в очереди.
     *
     * @param string $userId Владелец
     * @param DateTimeImmutable $availableAt Не раньше какого момента
     * @return void
     */
    #[\Override]
    public function delayQueuedUntil(string $userId, DateTimeImmutable $availableAt): void
    {
        $this->delayedUntil[$userId] = $availableAt;
    }

    /**
     * Подменяет состояние отклика в памяти.
     *
     * @param string $replyId Номер отклика
     * @param ReplyStatus $status Новое состояние
     * @return void
     */
    private function setStatus(string $replyId, ReplyStatus $status): void
    {
        $reply = $this->getToSend($replyId);
        $this->replies[$replyId] = new ReplyToSend(
            $reply->replyId,
            $reply->userId,
            $status,
            $reply->availableAt,
            $reply->letterText,
            $reply->vacancyUrl,
            $reply->hhResumeId,
        );
    }

    /**
     * Возвращает отклик в очередь (из «ошибка» и «предел»).
     *
     * @param string $replyId Номер отклика
     * @return void
     */
    #[\Override]
    public function requeue(string $replyId): void
    {
        if ($this->getToSend($replyId)->status->canBeRetriedManually()) {
            $this->setStatus($replyId, ReplyStatus::Queued);
        }
    }
}
