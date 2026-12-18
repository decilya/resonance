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
    public const int MAX_ATTEMPTS = 5;

    /** Размер пачки по умолчанию. */
    public const int DEFAULT_BATCH_SIZE = 50;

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
        // Подзапрос выбирает кандидатов, внешний UPDATE помечает их атомарно. FOR UPDATE SKIP LOCKED — единственное
        // разрешённое исключение (ADR-003, Приложение Б п. 9): строки, которые прямо сейчас захватывает другая
        // копия отправителя, пропускаются, а не ждут, поэтому две копии не захватят одни и те же строки.
        // Припаркованные (attempts >= MAX) не берём: они ждут ручного разбора.
        // Кандидаты выбираются в MATERIALIZED CTE: иначе планировщик может пересчитывать подзапрос с LIMIT для каждой строки
        // UPDATE и захватить больше строк, чем просили. Внешний SELECT возвращает строки в порядке создания: RETURNING порядок не гарантирует.
        $claimedRows = $this->connection->fetchAllAssociative(
            "WITH candidates AS MATERIALIZED (
                 SELECT id FROM outbox_events
                 WHERE published = FALSE
                   AND attempts < :maxAttempts
                   AND (locked_at IS NULL OR locked_at < NOW() - INTERVAL '30 seconds')
                 ORDER BY created_at, id
                 LIMIT :batchLimit
                 FOR UPDATE SKIP LOCKED
             ),
             claimed AS (
                 UPDATE outbox_events
                 SET locked_at = NOW(),
                     locked_by = :instanceId,
                     attempts = attempts + 1
                 WHERE id IN (SELECT id FROM candidates)
                 RETURNING id, event_type, topic, payload, attempts, created_at
             )
             SELECT id, event_type, topic, payload, attempts FROM claimed ORDER BY created_at, id",
            ['instanceId' => $instanceId, 'maxAttempts' => self::MAX_ATTEMPTS, 'batchLimit' => $limit],
        );

        $claimedEvents = [];
        foreach ($claimedRows as $row) {
            $claimedEvents[] = $this->toClaimedEvent(new TypedRow($row));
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
     * Считает события, которые ещё будут отправлены: неотправленные и не припаркованные (отставание публикации, TZ 5.5).
     *
     * @return int Число строк в очереди на отправку
     */
    #[\Override]
    public function countUnpublished(): int
    {
        return $this->count('SELECT COUNT(*) AS total FROM outbox_events WHERE published = FALSE AND attempts < :maxAttempts');
    }

    /**
     * Считает припаркованные события: исчерпали попытки и ждут ручного разбора.
     *
     * @return int Число припаркованных строк
     */
    #[\Override]
    public function countParked(): int
    {
        return $this->count('SELECT COUNT(*) AS total FROM outbox_events WHERE published = FALSE AND attempts >= :maxAttempts');
    }

    /**
     * Возвращает припаркованные события в очередь на отправку: сбрасывает счётчик попыток и аренду.
     * Вызывается вручную после устранения причины сбоя (команда app:outbox:requeue-parked).
     *
     * @return int Сколько событий возвращено в очередь
     */
    public function requeueParked(): int
    {
        return (int) $this->connection->executeStatement(
            'UPDATE outbox_events SET attempts = 0, locked_at = NULL, locked_by = NULL WHERE published = FALSE AND attempts >= :maxAttempts',
            ['maxAttempts' => self::MAX_ATTEMPTS],
        );
    }

    /**
     * Выполняет запрос с одним числом в столбце total и параметром :maxAttempts.
     *
     * @param string $sql Запрос
     * @return int Число
     */
    private function count(string $sql): int
    {
        $row = $this->connection->fetchAssociative($sql, ['maxAttempts' => self::MAX_ATTEMPTS]);

        return (new TypedRow($row === false ? [] : $row))->int('total');
    }

    /**
     * Превращает строку результата в объект события, распаковывая конверт payload.
     *
     * @param TypedRow $row Строка захваченного события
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
