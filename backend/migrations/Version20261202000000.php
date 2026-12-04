<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Базовая миграция схемы Резонанса.
 *
 * Создаёт все таблицы, необходимые для работы первой версии:
 * - users: пользователи системы (пока один — владелец)
 * - hh_sessions: зашифрованные данные входа в hh.ru
 * - resumes: резюме пользователя
 * - search_queries: поисковые запросы для мониторинга вакансий
 * - user_settings: настройки фильтрации, генерации писем, пейсинга
 * - vacancies: вакансии с hh.ru
 * - vacancy_evaluations: результаты оценки вакансий фильтрами
 * - replies: отклики на вакансии
 * - messages: входящие сообщения по откликам
 * - outbox_events: таблица исходящих событий для надёжной публикации в Kafka
 * - agent_log: журнал действий агента для аудита и разбора инцидентов
 *
 * Все таблицы используют UUID v7 как первичные ключи (time-ordered).
 * Внешние ключи с ON DELETE CASCADE для автоматической очистки связанных данных.
 * Индексы оптимизированы под типичные запросы: фильтрация по статусу, сортировка по времени.
 */
final class Version20261202000000 extends AbstractMigration
{
    /**
     * Возвращает описание миграции для отображения в списке выполненных миграций.
     *
     * @return string Описание миграции
     */
    public function getDescription(): string
    {
        return 'Базовая схема Резонанса: пользователи, сессии hh, резюме, настройки, вакансии, отклики, события';
    }

    /**
     * Применяет миграцию: создаёт все таблицы и индексы.
     *
     * @param Schema $schema Объект схемы базы данных для выполнения SQL-запросов
     */
    public function up(Schema $schema): void
    {
        // Расширение pgcrypto необходимо для функции gen_random_uuid()
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pgcrypto');

        // Таблица пользователей
        // В первой версии один пользователь (владелец), но структура готова к мультиарендности
        $this->addSql('CREATE TABLE users (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            email VARCHAR(255),
            phone VARCHAR(20),
            telegram_chat_id BIGINT,
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )');
        // Уникальные индексы с условием IS NOT NULL, чтобы разрешить несколько NULL
        $this->addSql('CREATE UNIQUE INDEX uniq_users_email ON users (email) WHERE email IS NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_users_phone ON users (phone) WHERE phone IS NOT NULL');

        // Таблица сессий hh.ru
        // Хранит зашифрованные cookies авторизации. Ключ шифрования имеет версию для ротации.
        $this->addSql('CREATE TABLE hh_sessions (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            encrypted_cookies BYTEA NOT NULL,
            nonce BYTEA NOT NULL,
            key_version SMALLINT NOT NULL DEFAULT 1,
            contact_type VARCHAR(10) NOT NULL CHECK (contact_type IN (\'phone\',\'email\')),
            contact_value VARCHAR(255) NOT NULL,
            expires_at TIMESTAMPTZ,
            last_used_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )');

        // Таблица резюме
        // content_json хранит полное резюме в формате JSONB для гибкости
        $this->addSql('CREATE TABLE resumes (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            hh_resume_id VARCHAR(50),
            title VARCHAR(255) NOT NULL,
            content_json JSONB NOT NULL,
            is_active BOOLEAN NOT NULL DEFAULT TRUE,
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )');

        // Таблица поисковых запросов
        // Уникальность по паре (user_id, query_text) предотвращает дубли
        $this->addSql('CREATE TABLE search_queries (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            query_text VARCHAR(255) NOT NULL,
            is_active BOOLEAN NOT NULL DEFAULT TRUE,
            UNIQUE (user_id, query_text)
        )');

        // Таблица настроек пользователя
        // Хранит все параметры фильтрации, генерации писем, пейсинга, выбора LLM
        $this->addSql('CREATE TABLE user_settings (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE UNIQUE,
            min_salary INT,
            salary_not_specified BOOLEAN NOT NULL DEFAULT TRUE,
            cities JSONB NOT NULL DEFAULT \'[]\',
            work_formats JSONB NOT NULL DEFAULT \'[]\',
            employment_types JSONB NOT NULL DEFAULT \'[]\',
            stop_words JSONB NOT NULL DEFAULT \'[]\',
            excluded_companies JSONB NOT NULL DEFAULT \'[]\',
            ai_filter_enabled BOOLEAN NOT NULL DEFAULT TRUE,
            ai_filter_prompt TEXT NOT NULL DEFAULT \'\',
            letter_tone VARCHAR(30) NOT NULL DEFAULT \'business_natural\',
            letter_contacts TEXT NOT NULL DEFAULT \'\',
            system_prompt TEXT NOT NULL DEFAULT \'\',
            ai_instructions TEXT NOT NULL DEFAULT \'\',
            llm_provider VARCHAR(30) NOT NULL DEFAULT \'ollama\',
            llm_model VARCHAR(50) NOT NULL DEFAULT \'qwen2.5:14b-instruct-q4_K_M\',
            llm_fallback_monthly_limit_rub INT NOT NULL DEFAULT 100,
            pacing_min_sec INT NOT NULL DEFAULT 30 CHECK (pacing_min_sec >= 10),
            pacing_max_sec INT NOT NULL DEFAULT 180 CHECK (pacing_max_sec <= 600),
            night_pause_enabled BOOLEAN NOT NULL DEFAULT TRUE,
            updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )');

        // Таблица вакансий
        // hh_vacancy_id — уникальный идентификатор вакансии на hh.ru
        // code_word — анти-спам слово, которое работодатель просит вставить в отклик
        $this->addSql('CREATE TABLE vacancies (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            hh_vacancy_id VARCHAR(50) NOT NULL UNIQUE,
            title VARCHAR(500) NOT NULL,
            description TEXT NOT NULL,
            company_name VARCHAR(500),
            company_hh_id VARCHAR(50),
            salary_from INT,
            salary_to INT,
            currency VARCHAR(3),
            city VARCHAR(200),
            work_format VARCHAR(50),
            employment VARCHAR(50),
            url TEXT NOT NULL,
            code_word VARCHAR(100),
            published_at TIMESTAMPTZ NOT NULL,
            parsed_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )');
        // Индекс для сортировки по дате публикации (новые вакансии сверху)
        $this->addSql('CREATE INDEX idx_vacancies_published ON vacancies (published_at DESC)');

        // Таблица оценок вакансий
        // Хранит результаты проверки вакансии фильтрами: какие правила сработали, оценка AI
        $this->addSql('CREATE TABLE vacancy_evaluations (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            vacancy_id UUID NOT NULL REFERENCES vacancies(id) ON DELETE CASCADE,
            user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            hard_filter_passed BOOLEAN NOT NULL,
            hard_filter_reason TEXT,
            ai_match BOOLEAN,
            ai_score SMALLINT CHECK (ai_score BETWEEN 0 AND 100),
            ai_reason TEXT,
            evaluated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
            UNIQUE (vacancy_id, user_id)
        )');
        // Индекс для статистики по пользователю за период
        $this->addSql('CREATE INDEX idx_evaluations_user_time ON vacancy_evaluations (user_id, evaluated_at)');

        // Таблица откликов
        // status: queued (в очереди), sent (отправлен), invitation (приглашение),
        // writing (пишут), rejected (отказ), error (ошибка), limit (предел), duplicate (повтор)
        // available_at: время, когда отклик можно отправить (для пейсинга и ночной паузы)
        $this->addSql('CREATE TABLE replies (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            resume_id UUID NOT NULL REFERENCES resumes(id),
            vacancy_id UUID NOT NULL REFERENCES vacancies(id),
            cover_letter_text TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT \'queued\'
                CHECK (status IN (\'queued\',\'sent\',\'invitation\',\'writing\',\'rejected\',\'error\',\'limit\',\'duplicate\')),
            available_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
            hh_negotiation_id VARCHAR(100),
            error_message TEXT,
            sent_at TIMESTAMPTZ,
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
            UNIQUE (user_id, vacancy_id)
        )');
        // Индексы для фильтрации по статусу и выборки готовых к отправке
        $this->addSql('CREATE INDEX idx_replies_user_status ON replies (user_id, status)');
        $this->addSql('CREATE INDEX idx_replies_queued_available ON replies (available_at) WHERE status = \'queued\'');
        $this->addSql('CREATE INDEX idx_replies_sent_at ON replies (sent_at)');

        // Таблица сообщений
        // Хранит входящие сообщения по откликам. Дедупликация по hh_message_id.
        $this->addSql('CREATE TABLE messages (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            reply_id UUID NOT NULL REFERENCES replies(id) ON DELETE CASCADE,
            hh_message_id VARCHAR(100) NOT NULL,
            from_type VARCHAR(20) NOT NULL CHECK (from_type IN (\'employer\',\'bot\',\'system\')),
            text TEXT NOT NULL,
            message_type VARCHAR(20) NOT NULL
                CHECK (message_type IN (\'invitation\',\'question\',\'survey\',\'rejection\',\'test\',\'other\')),
            received_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
            UNIQUE (reply_id, hh_message_id)
        )');
        // Индекс для выборки сообщений по отклику в хронологическом порядке
        $this->addSql('CREATE INDEX idx_messages_reply_time ON messages (reply_id, received_at)');

        // Таблица исходящих событий (Outbox Pattern)
        // Надёжная публикация событий в Kafka: сначала запись в БД в той же транзакции,
        // потом отдельный процесс отправляет в Kafka. Поля locked_at/locked_by/attempts
        // реализуют захват аренды для параллельной обработки несколькими отправителями.
        $this->addSql('CREATE TABLE outbox_events (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            aggregate_type VARCHAR(50) NOT NULL,
            aggregate_id UUID NOT NULL,
            event_type VARCHAR(100) NOT NULL,
            topic VARCHAR(100) NOT NULL,
            payload JSONB NOT NULL,
            published BOOLEAN NOT NULL DEFAULT FALSE,
            locked_at TIMESTAMPTZ,
            locked_by VARCHAR(100),
            attempts INT NOT NULL DEFAULT 0,
            last_error TEXT,
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )');
        // Индекс для выборки неопубликованных событий в порядке создания
        $this->addSql('CREATE INDEX idx_outbox_claimable ON outbox_events (created_at) WHERE published = FALSE');

        // Таблица журнала действий агента
        // Используется для аудита, разбора инцидентов, отображения отставания обработки.
        // correlation_id связывает записи одного цикла обработки (от поиска до отклика).
        $this->addSql('CREATE TABLE agent_log (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
            user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            action VARCHAR(50) NOT NULL,
            vacancy_id UUID REFERENCES vacancies(id) ON DELETE SET NULL,
            reply_id UUID REFERENCES replies(id) ON DELETE SET NULL,
            correlation_id UUID,
            details JSONB NOT NULL DEFAULT \'{}\',
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )');
        // Индексы для фильтрации по пользователю и сквозному номеру
        $this->addSql('CREATE INDEX idx_agent_log_user_time ON agent_log (user_id, created_at)');
        $this->addSql('CREATE INDEX idx_agent_log_correlation ON agent_log (correlation_id)');
    }

    /**
     * Откатывает миграцию: удаляет все таблицы в обратном порядке.
     * Порядок важен из-за внешних ключей: сначала таблицы с зависимостями, потом родительские.
     *
     * @param Schema $schema Объект схемы базы данных для выполнения SQL-запросов
     */
    public function down(Schema $schema): void
    {
        // Удаление в обратном порядке создания, чтобы избежать нарушений внешних ключей
        foreach ([
                     'agent_log', 'outbox_events', 'messages', 'replies',
                     'vacancy_evaluations', 'vacancies', 'user_settings',
                     'search_queries', 'resumes', 'hh_sessions', 'users',
                 ] as $table) {
            $this->addSql(sprintf('DROP TABLE IF EXISTS %s', $table));
        }
    }
}
