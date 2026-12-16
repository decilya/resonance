<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

use App\Shared\Domain\OutboxBacklogInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;

/**
 * Захват пачки исходящих событий «арендой» без пессимистичных блокировок (TZ 5.5, решение 3).
 *
 * Одна неделимая инструкция UPDATE ... RETURNING помечает строки именем отправителя и временем,
 * увеличивает счётчик попыток и возвращает захваченное. Чужая пометка старше 30 секунд считается
 * протухшей, и строка подхватывается снова — так событие не теряется, если отправитель упал.
 * Это единственное место с блокирующим поведением, и оно ограничено слоем обеспечения (Приложение Б, п. 9).
 */
final class LeaseClaimRepository implements OutboxBacklogInterface
{
    /** Сколько попыток отправки допускается, прежде чем событие будет припарковано. */
    public const MAX_ATTEMPTS = 5;

    /** Размер пачки по умолчанию. */
    public const DEFAULT_BATCH_SIZE = 50;

    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Захватывает до $limit самых старых неотправленных событий.
     *
     * @param string $instanceId Имя отправителя, ставится в пометку аренды
     * @param int $limit Максимальный размер пачки
     * @return list<ClaimedOutboxEvent> Захваченные события в порядке создания
     */
    public function claimBatch(string $instanceId, int $limit = self::DEFAULT_BATCH_SIZE): array
    {
        // Подзапрос выбирает кандидатов, внешний UPDATE помечает их атомарно.
        // Припаркованные (attempts >= MAX) не берём: они ждут ручного разбора.
        $claimedRows = $this->connection->fetchAllAssociative(
            "UPDATE outbox_events
             SET locked_at = NOW(),
                 locked_by = :instanceId,
                 attempts = attempts + 1
             WHERE id IN (
                 SELECT id FROM outbox_events
                 WHERE published = FALSE
                   AND attempts < :maxAttempts
                   AND (locked_at IS NULL OR locked_at < NOW() - INTERVAL '30 seconds')
                 ORDER BY created_at
                 LIMIT :batchLimit
             )
             RETURNING id, event_type, topic, payload, attempts, created_at",
            ['instanceId' => $instanceId, 'maxAttempts' => self::MAX_ATTEMPTS, 'batchLimit' => $limit],
        );

        // RETURNING не гарантирует порядок строк — восстанавливаем порядок создания.
        $claimedRows = array_map(static fn (array $row): TypedRow => new TypedRow($row), $claimedRows);
        usort($claimedRows, static fn (TypedRow $left, TypedRow $right): int => strcmp($left->string('created_at'), $right->string('created_at')));

        $claimedEvents = [];
        foreach ($claimedRows as $row) {
            $claimedEvents[] = $this->toClaimedEvent($row);
        }

        return $claimedEvents;
    }

    /**
     * Помечает событие отправленным и снимает аренду.
     *
     * @param string $eventId UUID строки в outbox_events
     * @return void
     */
    public function markPublished(string $eventId): void
    {
        $this->connection->executeStatement(
            'UPDATE outbox_events SET published = TRUE, locked_at = NULL, locked_by = NULL, last_error = NULL WHERE id = :id',
            ['id' => $eventId],
        );
    }

    /**
     * Записывает ошибку отправки. Аренда не снимается: она протухнет сама через 30 секунд,
     * что даёт естественную паузу перед повтором.
     *
     * @param string $eventId UUID строки в outbox_events
     * @param string $errorText Текст ошибки для разбора
     * @return void
     */
    public function markFailed(string $eventId, string $errorText): void
    {
        $this->connection->executeStatement(
            'UPDATE outbox_events SET last_error = :error WHERE id = :id',
            ['id' => $eventId, 'error' => $errorText],
        );
    }

    /**
     * Считает неотправленные события, включая припаркованные (отставание публикации, TZ 5.5).
     *
     * @return int Число неотправленных строк
     */
    public function countUnpublished(): int
    {
        $totalRow = $this->connection->fetchAssociative('SELECT COUNT(*) AS total FROM outbox_events WHERE published = FALSE');

        return (new TypedRow($totalRow === false ? [] : $totalRow))->int('total');
    }

    /**
     * Превращает строку результата в объект события, распаковывая конверт payload.
     *
     * @param TypedRow $row Строка из RETURNING
     * @return ClaimedOutboxEvent Событие для отправки
     */
    private function toClaimedEvent(TypedRow $row): ClaimedOutboxEvent
    {
        /** @var array{messageKey: string, correlationId: string, data: array<string, mixed>} $envelope */
        $envelope = json_decode($row->string('payload'), true, 512, JSON_THROW_ON_ERROR);

        return new ClaimedOutboxEvent(
            $row->string('id'),
            $row->string('event_type'),
            $row->string('topic'),
            $envelope['messageKey'],
            $envelope['correlationId'],
            json_encode($envelope['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $row->int('attempts'),
        );
    }
}
