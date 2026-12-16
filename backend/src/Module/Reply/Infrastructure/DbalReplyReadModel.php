<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Reply\Application\ReplyListItem;
use App\Module\Reply\Application\ReplyListTab;
use App\Module\Reply\Application\ReplyMessageView;
use App\Module\Reply\Application\ReplyPage;
use App\Module\Reply\Application\ReplyReadModelInterface;
use App\Module\Reply\Domain\ReplyStatus;
use App\Shared\Infrastructure\Persistence\TypedRow;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use OutOfBoundsException;

/**
 * Список откликов и переписка для интерфейса: запросы к таблицам replies, vacancies и messages.
 */
final class DbalReplyReadModel implements ReplyReadModelInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Читает страницу списка откликов, свежие первыми.
     *
     * @param string $userId UUID владельца
     * @param ReplyListTab $tab Вкладка
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы
     * @return ReplyPage Страница и общее число
     */
    #[\Override]
    public function list(string $userId, ReplyListTab $tab, int $page, int $perPage): ReplyPage
    {
        $tabCondition = match ($tab) {
            ReplyListTab::All => 'TRUE',
            ReplyListTab::Invitation => "r.status = 'invitation'",
            ReplyListTab::Writing => "r.status = 'writing'",
            ReplyListTab::Rejected => "r.status = 'rejected'",
        };
        $from = 'FROM replies r JOIN vacancies v ON v.id = r.vacancy_id WHERE r.user_id = :userId AND ' . $tabCondition;

        $totalRow = $this->connection->fetchAssociative('SELECT COUNT(*) AS total ' . $from, ['userId' => $userId]);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.id, v.title, v.company_name, v.salary_from, v.salary_to, r.status, r.sent_at ' . $from
            . ' ORDER BY COALESCE(r.sent_at, r.created_at) DESC, r.id LIMIT :limit OFFSET :offset',
            ['userId' => $userId, 'limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        $items = [];
        foreach ($rows as $row) {
            $replyRow = new TypedRow($row);
            $sentAt = $replyRow->nullableString('sent_at');
            $items[] = new ReplyListItem(
                $replyRow->string('id'),
                $replyRow->string('title'),
                $replyRow->nullableString('company_name'),
                $replyRow->nullableInt('salary_from'),
                $replyRow->nullableInt('salary_to'),
                ReplyStatus::from($replyRow->string('status')),
                $sentAt === null ? null : new DateTimeImmutable($sentAt),
            );
        }

        return new ReplyPage($items, (new TypedRow($totalRow === false ? [] : $totalRow))->int('total'));
    }

    /**
     * Читает переписку по отклику владельца.
     *
     * @param string $userId UUID владельца
     * @param string $replyId UUID отклика
     * @return list<ReplyMessageView> Сообщения, старые первыми
     * @throws OutOfBoundsException Если отклика нет у этого владельца
     */
    #[\Override]
    public function messages(string $userId, string $replyId): array
    {
        $owned = $this->connection->fetchOne('SELECT 1 FROM replies WHERE id = :id AND user_id = :userId', ['id' => $replyId, 'userId' => $userId]);
        if ($owned === false) {
            throw new OutOfBoundsException(sprintf('Отклик %s не найден', $replyId));
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, from_type, text, message_type, received_at FROM messages WHERE reply_id = :replyId ORDER BY received_at, id',
            ['replyId' => $replyId],
        );

        return array_map(static function (array $row): ReplyMessageView {
            $messageRow = new TypedRow($row);

            return new ReplyMessageView(
                $messageRow->string('id'),
                $messageRow->string('from_type'),
                $messageRow->string('text'),
                $messageRow->string('message_type'),
                new DateTimeImmutable($messageRow->string('received_at')),
            );
        }, $rows);
    }
}
