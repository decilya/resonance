<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Reply\Domain\LetterFeedbackRepositoryInterface;
use Doctrine\DBAL\Connection;

/**
 * Пометки «плохое письмо» в журнале действий (agent_log, action = letter_marked_bad):
 * отдельной таблицы эталонов в схеме нет, а журнал уже хранит JSON-подробности и ссылку на отклик.
 */
final class DoctrineLetterFeedbackRepository implements LetterFeedbackRepositoryInterface
{
    /** Действие журнала для пометки письма. */
    public const ACTION = 'letter_marked_bad';

    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Записывает пометку со снимком текста письма.
     *
     * @param string $userId UUID владельца
     * @param string $replyId UUID отклика
     * @param string $letterText Текст письма
     * @return void
     */
    public function recordBadLetter(string $userId, string $replyId, string $letterText): void
    {
        $this->connection->executeStatement(
            'INSERT INTO agent_log (user_id, action, reply_id, details) VALUES (:userId, :action, :replyId, CAST(:details AS jsonb))',
            [
                'userId' => $userId,
                'action' => self::ACTION,
                'replyId' => $replyId,
                'details' => json_encode(['letterText' => $letterText], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
        );
    }
}
