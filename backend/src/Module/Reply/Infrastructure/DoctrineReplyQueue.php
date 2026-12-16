<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Letter\Application\QueuedReply;
use App\Module\Letter\Application\ReplyQueueInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Постановка отклика в очередь: реализация открытого интерфейса модуля откликов для модуля писем.
 *
 * Идемпотентность — по уникальному ключу (user_id, vacancy_id): повторная постановка
 * той же пары возвращает уже существующий отклик (TZ 5.3, п. 4).
 */
final class DoctrineReplyQueue implements ReplyQueueInterface
{
    /**
     * @param Connection $connection Подключение к базе (то же, что у транзакции обработчика)
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Создаёт отклик в состоянии «в очереди» или возвращает уже существующий для этой пары.
     *
     * @param string $userId UUID владельца
     * @param string $resumeId UUID резюме
     * @param string $vacancyId UUID вакансии
     * @param string $letterText Итоговый текст письма
     * @return QueuedReply Номер отклика и признак «создан сейчас»
     */
    #[\Override]
    public function enqueue(string $userId, string $resumeId, string $vacancyId, string $letterText): QueuedReply
    {
        $inserted = $this->connection->fetchAssociative(
            'INSERT INTO replies (id, user_id, resume_id, vacancy_id, cover_letter_text)
             VALUES (:id, :userId, :resumeId, :vacancyId, :letterText)
             ON CONFLICT (user_id, vacancy_id) DO NOTHING
             RETURNING id',
            ['id' => Uuid::v7()->toRfc4122(), 'userId' => $userId, 'resumeId' => $resumeId, 'vacancyId' => $vacancyId, 'letterText' => $letterText],
        );
        if ($inserted !== false) {
            return new QueuedReply((new TypedRow($inserted))->string('id'), true);
        }

        // Пара уже была (повторная доставка): отдаём существующий отклик.
        $existing = $this->connection->fetchAssociative(
            'SELECT id FROM replies WHERE user_id = :userId AND vacancy_id = :vacancyId',
            ['userId' => $userId, 'vacancyId' => $vacancyId],
        );

        return new QueuedReply((new TypedRow($existing === false ? [] : $existing))->string('id'), false);
    }
}
