<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Infrastructure;

use App\Module\Agent\Application\SentTodayCounterInterface;
use App\Module\Dashboard\Application\DailyCount;
use App\Module\Dashboard\Application\DashboardReadModelInterface;
use App\Module\Dashboard\Application\ReasonCount;
use App\Shared\Infrastructure\Persistence\TypedRow;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Запросы сводки к таблицам PostgreSQL. Сутки считаются по Москве (AT TIME ZONE 'Europe/Moscow').
 * Заодно отвечает модулю помощника, сколько откликов отправлено сегодня.
 */
final class DbalDashboardReadModel implements DashboardReadModelInterface, SentTodayCounterInterface
{
    /** Формат момента для параметров запросов. */
    private const string DATABASE_MOMENT_FORMAT = 'Y-m-d H:i:sP';

    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Считает отправленные отклики за период.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return int Число откликов
     */
    #[\Override]
    public function countSent(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return $this->count(
            'SELECT COUNT(*) AS total FROM replies WHERE user_id = :userId AND sent_at >= :from AND sent_at < :to',
            ['userId' => $userId, 'from' => $from->format(self::DATABASE_MOMENT_FORMAT), 'to' => $to->format(self::DATABASE_MOMENT_FORMAT)],
        );
    }

    /**
     * Считает отклики, получившие приглашение за период (по времени сообщения).
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return int Число откликов
     */
    #[\Override]
    public function countInvitations(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return $this->count(
            "SELECT COUNT(DISTINCT m.reply_id) AS total
             FROM messages m JOIN replies r ON r.id = m.reply_id
             WHERE r.user_id = :userId AND m.message_type = 'invitation' AND m.received_at >= :from AND m.received_at < :to",
            ['userId' => $userId, 'from' => $from->format(self::DATABASE_MOMENT_FORMAT), 'to' => $to->format(self::DATABASE_MOMENT_FORMAT)],
        );
    }

    /**
     * Считает вакансии, отсеянные простыми правилами.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return int Число вакансий
     */
    #[\Override]
    public function countRejectedByRules(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return $this->count(
            'SELECT COUNT(*) AS total FROM vacancy_evaluations
             WHERE user_id = :userId AND hard_filter_passed = FALSE AND evaluated_at >= :from AND evaluated_at < :to',
            ['userId' => $userId, 'from' => $from->format(self::DATABASE_MOMENT_FORMAT), 'to' => $to->format(self::DATABASE_MOMENT_FORMAT)],
        );
    }

    /**
     * Считает вакансии, отсеянные моделью (простые правила пройдены).
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return int Число вакансий
     */
    #[\Override]
    public function countRejectedByModel(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return $this->count(
            'SELECT COUNT(*) AS total FROM vacancy_evaluations
             WHERE user_id = :userId AND hard_filter_passed = TRUE AND ai_match = FALSE AND evaluated_at >= :from AND evaluated_at < :to',
            ['userId' => $userId, 'from' => $from->format(self::DATABASE_MOMENT_FORMAT), 'to' => $to->format(self::DATABASE_MOMENT_FORMAT)],
        );
    }

    /**
     * Считает отправки начиная с момента.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $since Начало окна
     * @return int Число откликов
     */
    #[\Override]
    public function countSentSince(string $userId, DateTimeImmutable $since): int
    {
        return $this->count(
            'SELECT COUNT(*) AS total FROM replies WHERE user_id = :userId AND sent_at >= :since',
            ['userId' => $userId, 'since' => $since->format(self::DATABASE_MOMENT_FORMAT)],
        );
    }

    /**
     * Считает отправленные отклики сегодня (с московской полуночи).
     *
     * @param string $userId UUID владельца
     * @return int Число откликов
     */
    #[\Override]
    public function countSentToday(string $userId): int
    {
        return $this->count(
            "SELECT COUNT(*) AS total FROM replies
             WHERE user_id = :userId AND sent_at >= date_trunc('day', NOW() AT TIME ZONE 'Europe/Moscow') AT TIME ZONE 'Europe/Moscow'",
            ['userId' => $userId],
        );
    }

    /**
     * Считает все отправленные отклики.
     *
     * @param string $userId UUID владельца
     * @return int Число откликов
     */
    #[\Override]
    public function countTotalSent(string $userId): int
    {
        return $this->count('SELECT COUNT(*) AS total FROM replies WHERE user_id = :userId AND sent_at IS NOT NULL', ['userId' => $userId]);
    }

    /**
     * Считает отклики, получившие приглашение, за всё время.
     *
     * @param string $userId UUID владельца
     * @return int Число откликов
     */
    #[\Override]
    public function countTotalInvitations(string $userId): int
    {
        return $this->count(
            "SELECT COUNT(DISTINCT m.reply_id) AS total
             FROM messages m JOIN replies r ON r.id = m.reply_id
             WHERE r.user_id = :userId AND m.message_type = 'invitation'",
            ['userId' => $userId],
        );
    }

    /**
     * Отправки по московским дням.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return list<DailyCount> Числа по дням
     */
    #[\Override]
    public function sentPerDay(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->dailyCounts(
            "SELECT to_char(sent_at AT TIME ZONE 'Europe/Moscow', 'YYYY-MM-DD') AS day, COUNT(*) AS total
             FROM replies WHERE user_id = :userId AND sent_at >= :from AND sent_at < :to
             GROUP BY day ORDER BY day",
            $userId,
            $from,
            $to,
        );
    }

    /**
     * Приглашения по московским дням.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return list<DailyCount> Числа по дням
     */
    #[\Override]
    public function invitationsPerDay(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->dailyCounts(
            "SELECT to_char(m.received_at AT TIME ZONE 'Europe/Moscow', 'YYYY-MM-DD') AS day, COUNT(DISTINCT m.reply_id) AS total
             FROM messages m JOIN replies r ON r.id = m.reply_id
             WHERE r.user_id = :userId AND m.message_type = 'invitation' AND m.received_at >= :from AND m.received_at < :to
             GROUP BY day ORDER BY day",
            $userId,
            $from,
            $to,
        );
    }

    /**
     * Причины отсева: имя правила из «имя: причина» либо ai_filter.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return list<ReasonCount> Причины с количеством
     */
    #[\Override]
    public function rejectionReasonCounts(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT CASE WHEN hard_filter_passed = FALSE THEN split_part(hard_filter_reason, ':', 1) ELSE 'ai_filter' END AS reason,
                    COUNT(*) AS total
             FROM vacancy_evaluations
             WHERE user_id = :userId AND (hard_filter_passed = FALSE OR ai_match = FALSE)
               AND evaluated_at >= :from AND evaluated_at < :to
             GROUP BY reason",
            ['userId' => $userId, 'from' => $from->format(self::DATABASE_MOMENT_FORMAT), 'to' => $to->format(self::DATABASE_MOMENT_FORMAT)],
        );

        return array_map(static function (array $row): ReasonCount {
            $reasonRow = new TypedRow($row);

            return new ReasonCount($reasonRow->string('reason'), $reasonRow->int('total'));
        }, $rows);
    }

    /**
     * Выполняет запрос с одним числом в столбце total.
     *
     * @param string $sql Запрос, возвращающий столбец total
     * @param array<string, string> $parameters Параметры запроса
     * @return int Число
     */
    private function count(string $sql, array $parameters): int
    {
        $row = $this->connection->fetchAssociative($sql, $parameters);

        return (new TypedRow($row === false ? [] : $row))->int('total');
    }

    /**
     * Выполняет запрос «день и число» за период.
     *
     * @param string $sql Запрос со столбцами day и total и параметрами userId, from, to
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return list<DailyCount> Числа по дням
     */
    private function dailyCounts(string $sql, string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->connection->fetchAllAssociative(
            $sql,
            ['userId' => $userId, 'from' => $from->format(self::DATABASE_MOMENT_FORMAT), 'to' => $to->format(self::DATABASE_MOMENT_FORMAT)],
        );

        return array_map(static function (array $row): DailyCount {
            $dayRow = new TypedRow($row);

            return new DailyCount($dayRow->string('day'), $dayRow->int('total'));
        }, $rows);
    }
}
