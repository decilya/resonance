<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Reply\Domain\LetterFeedbackRepositoryInterface;
use Doctrine\DBAL\Connection;

/**
 * Пометки «плохое письмо» в таблице эталонов letter_reference_samples (ADR-008): из неё ночной прогон
 * берёт письма, которые модель не должна повторять. Повторная пометка того же отклика ничего не меняет.
 */
final class DoctrineLetterFeedbackRepository implements LetterFeedbackRepositoryInterface
{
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
    #[\Override]
    public function recordBadLetter(string $userId, string $replyId, string $letterText): void
    {
        $this->connection->executeStatement(
            'INSERT INTO letter_reference_samples (user_id, reply_id, letter_text) VALUES (:userId, :replyId, :letterText)
             ON CONFLICT (reply_id) DO NOTHING',
            ['userId' => $userId, 'replyId' => $replyId, 'letterText' => $letterText],
        );
    }
}
