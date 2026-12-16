<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Изменения схемы по итогам ревью (ADR-008, блок 14):
 * - hh_sessions.contact_type допускает значение import (ручная вставка данных браузера вместо пометки в contact_value);
 * - таблица letter_reference_samples — набор эталонов «плохих писем» вместо записей agent_log;
 * - user_settings.hh_risk_consent_at — согласие владельца с риском блокировки (TZ 13);
 * - replies.limit_reason и limit_until — почему и до какого момента отклик ждёт освобождения предела;
 * - индекс под опрос переписки по отправленным откликам.
 */
final class Version20261217000000 extends AbstractMigration
{
    /**
     * Описание миграции для списка выполненных.
     *
     * @return string Описание
     */
    public function getDescription(): string
    {
        return 'Тип контакта import, эталоны писем, согласие с риском, причина предела отклика, индекс опроса переписки';
    }

    /**
     * Применяет изменения схемы и переносит прежние пометки плохих писем.
     *
     * @param Schema $schema Схема базы данных
     */
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE hh_sessions DROP CONSTRAINT hh_sessions_contact_type_check');
        $this->addSql("ALTER TABLE hh_sessions ADD CONSTRAINT hh_sessions_contact_type_check CHECK (contact_type IN ('phone','email','import'))");
        // Прежние импортированные сессии были помечены значением контакта manual-import при типе email.
        $this->addSql("UPDATE hh_sessions SET contact_type = 'import' WHERE contact_value = 'manual-import'");

        $this->addSql('CREATE TABLE letter_reference_samples (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            reply_id UUID REFERENCES replies(id) ON DELETE SET NULL,
            letter_text TEXT NOT NULL,
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
            UNIQUE (reply_id)
        )');
        $this->addSql('CREATE INDEX idx_letter_samples_user_time ON letter_reference_samples (user_id, created_at)');
        // Пометки, которые раньше хранились в журнале действий, переезжают в таблицу эталонов.
        $this->addSql("INSERT INTO letter_reference_samples (user_id, reply_id, letter_text, created_at)
            SELECT user_id, reply_id, details->>'letterText', created_at FROM agent_log
            WHERE action = 'letter_marked_bad' AND details->>'letterText' IS NOT NULL
            ON CONFLICT (reply_id) DO NOTHING");
        $this->addSql("DELETE FROM agent_log WHERE action = 'letter_marked_bad'");

        $this->addSql('ALTER TABLE user_settings ADD COLUMN hh_risk_consent_at TIMESTAMPTZ');

        $this->addSql('ALTER TABLE replies ADD COLUMN limit_reason VARCHAR(20) CHECK (limit_reason IN (\'daily_window\',\'hh_limit\'))');
        $this->addSql('ALTER TABLE replies ADD COLUMN limit_until TIMESTAMPTZ');
        $this->addSql("CREATE INDEX idx_replies_polling ON replies (sent_at) WHERE status IN ('sent','writing','invitation') AND hh_negotiation_id IS NOT NULL");
    }

    /**
     * Откатывает изменения: эталоны возвращаются в журнал действий, import снова становится email с пометкой.
     *
     * @param Schema $schema Схема базы данных
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_replies_polling');
        $this->addSql('ALTER TABLE replies DROP COLUMN limit_until');
        $this->addSql('ALTER TABLE replies DROP COLUMN limit_reason');
        $this->addSql('ALTER TABLE user_settings DROP COLUMN hh_risk_consent_at');

        $this->addSql("INSERT INTO agent_log (user_id, action, reply_id, details, created_at)
            SELECT user_id, 'letter_marked_bad', reply_id, jsonb_build_object('letterText', letter_text), created_at FROM letter_reference_samples");
        $this->addSql('DROP TABLE letter_reference_samples');

        $this->addSql("UPDATE hh_sessions SET contact_type = 'email' WHERE contact_type = 'import'");
        $this->addSql('ALTER TABLE hh_sessions DROP CONSTRAINT hh_sessions_contact_type_check');
        $this->addSql("ALTER TABLE hh_sessions ADD CONSTRAINT hh_sessions_contact_type_check CHECK (contact_type IN ('phone','email'))");
    }
}
