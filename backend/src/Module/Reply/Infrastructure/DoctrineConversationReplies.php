<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Message\Application\ConversationStatusUpdaterInterface;
use App\Module\Message\Application\TrackedRepliesProviderInterface;
use App\Module\Message\Application\TrackedReply;
use App\Module\Reply\Domain\ReplyStatus;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/**
 * Открытый интерфейс модуля откликов для сообщений: какие отклики опрашивать и как
 * сдвигать их состояние по ходу переписки.
 */
final class DoctrineConversationReplies implements TrackedRepliesProviderInterface, ConversationStatusUpdaterInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Отправленные отклики с номером переписки: отправлен, «пишут» или приглашение (переписка ещё может продолжаться).
     *
     * @return list<TrackedReply> Отклики, старые первыми
     */
    #[\Override]
    public function findRepliesToPoll(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT r.id, r.user_id, r.hh_negotiation_id, v.url
             FROM replies r
             JOIN vacancies v ON v.id = r.vacancy_id
             WHERE r.status IN ('sent', 'writing', 'invitation') AND r.hh_negotiation_id IS NOT NULL
             ORDER BY r.sent_at",
        );

        $trackedReplies = [];
        foreach ($rows as $row) {
            $replyRow = new TypedRow($row);
            $trackedReplies[] = new TrackedReply(
                $replyRow->string('id'),
                $replyRow->string('user_id'),
                $replyRow->string('hh_negotiation_id'),
                $replyRow->string('url'),
            );
        }

        return $trackedReplies;
    }

    /**
     * Переводит отклик в новое состояние, только если текущее допускает такой переход.
     *
     * @param string $replyId UUID отклика
     * @param ReplyStatus $status Целевое состояние
     * @return void
     * @throws InvalidArgumentException Если состояние не относится к переписке
     */
    #[\Override]
    public function moveTo(string $replyId, ReplyStatus $status): void
    {
        $allowedPredecessors = $status->conversationPredecessors();
        if ($allowedPredecessors === []) {
            throw new InvalidArgumentException(sprintf('Состояние %s не относится к переписке', $status->value));
        }

        $this->connection->executeStatement(
            'UPDATE replies SET status = :status WHERE id = :id AND status IN (:predecessors)',
            [
                'id' => $replyId,
                'status' => $status->value,
                'predecessors' => array_map(static fn (ReplyStatus $predecessor): string => $predecessor->value, $allowedPredecessors),
            ],
            ['predecessors' => ArrayParameterType::STRING],
        );
    }
}
