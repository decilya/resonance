<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure;

use App\Module\Letter\Application\HhResume;
use App\Module\Letter\Domain\Resume;
use App\Module\Letter\Domain\ResumeRepositoryInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;

/**
 * Резюме владельца в таблице resumes. Текст лежит в content_json как {"text": "..."}.
 * Синхронизация идемпотентна: уникальный индекс по паре «владелец и номер на hh.ru».
 */
final class DbalResumeRepository implements ResumeRepositoryInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Все резюме владельца, свежие первыми.
     *
     * @param string $userId UUID владельца
     * @return list<Resume> Резюме
     */
    #[\Override]
    public function findAll(string $userId): array
    {
        $resumes = [];
        $rows = $this->connection->fetchAllAssociative(
            "SELECT id, hh_resume_id, title, COALESCE(content_json->>'text', '') AS text, is_active
             FROM resumes WHERE user_id = :userId ORDER BY created_at DESC, id DESC",
            ['userId' => $userId],
        );
        foreach ($rows as $row) {
            $resumeRow = new TypedRow($row);
            $resumes[] = new Resume(
                $resumeRow->string('id'),
                $resumeRow->nullableString('hh_resume_id'),
                $resumeRow->string('title'),
                $resumeRow->string('text'),
                $resumeRow->bool('is_active'),
            );
        }

        return $resumes;
    }

    /**
     * Добавляет новые резюме и обновляет названия известных; непустой текст с hh.ru заменяет текст, пустой — оставляет прежний.
     *
     * @param string $userId UUID владельца
     * @param list<HhResume> $hhResumes Резюме с hh.ru
     * @return void
     */
    #[\Override]
    public function saveSynced(string $userId, array $hhResumes): void
    {
        foreach ($hhResumes as $hhResume) {
            $this->connection->executeStatement(
                "INSERT INTO resumes (id, user_id, hh_resume_id, title, content_json)
                 VALUES (:id, :userId, :hhResumeId, :title, jsonb_build_object('text', CAST(:text AS text)))
                 ON CONFLICT (user_id, hh_resume_id) WHERE hh_resume_id IS NOT NULL DO UPDATE SET
                     title = EXCLUDED.title,
                     content_json = CASE WHEN EXCLUDED.content_json->>'text' <> '' THEN EXCLUDED.content_json ELSE resumes.content_json END",
                ['id' => Uuid::v7()->toRfc4122(), 'userId' => $userId, 'hhResumeId' => $hhResume->hhResumeId, 'title' => $hhResume->title, 'text' => $hhResume->text],
            );
        }
    }

    /**
     * Правка резюме владельцем.
     *
     * @param string $userId UUID владельца
     * @param string $resumeId UUID резюме
     * @param string $title Название
     * @param string $text Текст для модели
     * @param bool $isActive Участвует ли в откликах
     * @return bool true, если строка изменена
     */
    #[\Override]
    public function update(string $userId, string $resumeId, string $title, string $text, bool $isActive): bool
    {
        return $this->connection->executeStatement(
            "UPDATE resumes SET title = :title, content_json = jsonb_build_object('text', CAST(:text AS text)), is_active = :isActive
             WHERE id = :id AND user_id = :userId",
            ['id' => $resumeId, 'userId' => $userId, 'title' => $title, 'text' => $text, 'isActive' => $isActive],
            ['isActive' => ParameterType::BOOLEAN],
        ) === 1;
    }
}
