<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Reply\Domain\LimitReason;
use App\Module\Reply\Domain\ReplyRepositoryInterface;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Domain\ReplyToSend;
use App\Shared\Infrastructure\Persistence\TypedRow;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use OutOfBoundsException;

/**
 * Хранилище откликов на PostgreSQL. Переходы состояний защищены условием в UPDATE:
 * уже отправленный или обработанный отклик повторной пометкой не перезаписывается.
 */
final class DoctrineReplyRepository implements ReplyRepositoryInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Загружает отклик вместе с адресом вакансии и номером резюме на hh.ru.
     *
     * @param string $replyId UUID отклика
     * @return ReplyToSend Отклик для отправки
     * @throws OutOfBoundsException Если отклика нет
     */
    #[\Override]
    public function getToSend(string $replyId): ReplyToSend
    {
        $row = $this->connection->fetchAssociative(
            'SELECT r.id, r.user_id, r.status, r.available_at, r.cover_letter_text, v.url, rs.hh_resume_id
             FROM replies r
             JOIN vacancies v ON v.id = r.vacancy_id
             JOIN resumes rs ON rs.id = r.resume_id
             WHERE r.id = :id',
            ['id' => $replyId],
        );
        if ($row === false) {
            throw new OutOfBoundsException(sprintf('Отклик %s не найден', $replyId));
        }
        $replyRow = new TypedRow($row);

        return new ReplyToSend(
            $replyRow->string('id'),
            $replyRow->string('user_id'),
            ReplyStatus::from($replyRow->string('status')),
            new DateTimeImmutable($replyRow->string('available_at')),
            $replyRow->string('cover_letter_text'),
            $replyRow->string('url'),
            $replyRow->nullableString('hh_resume_id'),
        );
    }

    /**
     * Помечает отклик отправленным, если он ещё не отправлен.
     *
     * @param string $replyId UUID отклика
     * @param string|null $negotiationId Номер переписки на hh.ru; null, если процесс его не сообщил
     * @param DateTimeImmutable $sentAt Момент отправки
     * @return void
     */
    #[\Override]
    public function markSent(string $replyId, ?string $negotiationId, DateTimeImmutable $sentAt): void
    {
        $this->connection->executeStatement(
            "UPDATE replies
             SET status = 'sent', hh_negotiation_id = :negotiationId, sent_at = :sentAt, error_message = NULL, limit_reason = NULL, limit_until = NULL
             WHERE id = :id AND status IN ('queued', 'limit', 'error')",
            ['id' => $replyId, 'negotiationId' => $negotiationId, 'sentAt' => $sentAt->format('Y-m-d H:i:sP')],
        );
    }

    /**
     * Меняет состояние неотправленного отклика.
     *
     * @param string $replyId UUID отклика
     * @param ReplyStatus $status Новое состояние
     * @param string $errorMessage Текст ошибки; пусто — поле ошибки очищается
     * @return void
     */
    #[\Override]
    public function markStatus(string $replyId, ReplyStatus $status, string $errorMessage): void
    {
        $this->connection->executeStatement(
            "UPDATE replies
             SET status = :status, error_message = NULLIF(:errorMessage, ''), limit_reason = NULL, limit_until = NULL
             WHERE id = :id AND status IN ('queued', 'limit', 'error')",
            ['id' => $replyId, 'status' => $status->value, 'errorMessage' => $errorMessage],
        );
    }

    /**
     * Переводит отклик в «предел» с причиной и сроком.
     *
     * @param string $replyId UUID отклика
     * @param LimitReason $reason Чей предел исчерпан
     * @param DateTimeImmutable $until Когда имеет смысл попробовать снова
     * @return void
     */
    #[\Override]
    public function markLimited(string $replyId, LimitReason $reason, DateTimeImmutable $until): void
    {
        $this->connection->executeStatement(
            "UPDATE replies SET status = 'limit', limit_reason = :reason, limit_until = :until, error_message = NULL
             WHERE id = :id AND status IN ('queued', 'limit', 'error')",
            ['id' => $replyId, 'reason' => $reason->value, 'until' => $until->format('Y-m-d H:i:sP')],
        );
    }

    /**
     * Сдвигает доступность откликов владельца в очереди, не приближая её.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $availableAt Момент, раньше которого отправлять нельзя
     * @return void
     */
    #[\Override]
    public function delayQueuedUntil(string $userId, DateTimeImmutable $availableAt): void
    {
        $this->connection->executeStatement(
            "UPDATE replies SET available_at = GREATEST(available_at, :availableAt) WHERE user_id = :userId AND status = 'queued'",
            ['userId' => $userId, 'availableAt' => $availableAt->format('Y-m-d H:i:sP')],
        );
    }

    /**
     * Возвращает отклик в очередь: доступен сразу, ошибка очищается.
     *
     * @param string $replyId UUID отклика
     * @return void
     */
    #[\Override]
    public function requeue(string $replyId): void
    {
        $this->connection->executeStatement(
            "UPDATE replies SET status = 'queued', error_message = NULL, limit_reason = NULL, limit_until = NULL, available_at = NOW() WHERE id = :id AND status IN ('error', 'limit')",
            ['id' => $replyId],
        );
    }
}
