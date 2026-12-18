<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Резюме с hh.ru синхронизируются повторно, поэтому пара «владелец и номер на hh.ru» должна быть уникальной:
 * повторная синхронизация обновляет строку, а не плодит дубли (идемпотентность — уникальным ключом, а не проверкой).
 * Резюме без номера на hh.ru (введённые вручную) ключом не связаны.
 */
final class Version20261218000000 extends AbstractMigration
{
    /**
     * Описание миграции для списка выполненных.
     *
     * @return string Описание
     */
    public function getDescription(): string
    {
        return 'Уникальность резюме по паре «владелец и номер на hh.ru»';
    }

    /**
     * Добавляет частичный уникальный индекс.
     *
     * @param Schema $schema Схема базы данных
     */
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX uniq_resumes_user_hh_resume ON resumes (user_id, hh_resume_id) WHERE hh_resume_id IS NOT NULL');
    }

    /**
     * Убирает индекс.
     *
     * @param Schema $schema Схема базы данных
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_resumes_user_hh_resume');
    }
}
