<?php

declare(strict_types=1);

namespace Tests\Integration\Shared\Maintenance;

use App\Shared\Infrastructure\Maintenance\ExpiredDataPurger;
use App\Shared\Infrastructure\Maintenance\RetentionRepository;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;

/**
 * Очистка применяет сроки хранения: исходящие события — 7 дней, журнал действий — 90.
 */
final class ExpiredDataPurgerTest extends IntegrationTestCase
{
    /**
     * Старые опубликованные события и записи журнала удалены, свежие остались; отчёт говорит, сколько удалено.
     *
     * @return void
     */
    public function testPurgeAppliesRetentionPeriods(): void
    {
        $userId = $this->insertUser();
        foreach ([['8 days', true], ['6 days', true], ['30 days', false]] as [$age, $published]) {
            $this->connection->executeStatement(
                "INSERT INTO outbox_events (id, aggregate_type, aggregate_id, event_type, topic, payload, published, created_at)
                 VALUES (:id, 'x', :aggregateId, 'x.y', 'x.y', '{}'::jsonb, :published, NOW() - CAST(:age AS interval))",
                ['id' => Uuid::v7()->toRfc4122(), 'aggregateId' => Uuid::v7()->toRfc4122(), 'published' => $published, 'age' => $age],
                ['published' => ParameterType::BOOLEAN],
            );
        }
        foreach ([100, 1] as $ageDays) {
            $this->connection->executeStatement(
                "INSERT INTO agent_log (user_id, action, created_at) VALUES (:userId, 'search_cycle', NOW() - make_interval(days => :days))",
                ['userId' => $userId, 'days' => $ageDays],
            );
        }

        $report = (new ExpiredDataPurger(new RetentionRepository($this->connection)))->purge();

        self::assertSame(1, $report->outboxEvents);
        self::assertSame(1, $report->logEntries);
        self::assertSame(2, $this->fetchInteger('SELECT COUNT(*) FROM outbox_events'));
    }
}
