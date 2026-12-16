<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure;

use App\Shared\Domain\OutboxEvent;
use App\Shared\Infrastructure\Kafka\KafkaEventProducer;
use App\Shared\Application\Correlation\CorrelationContext;
use App\Shared\Infrastructure\Outbox\LeaseClaimRepository;
use App\Shared\Infrastructure\Outbox\OutboxBatchPublisher;
use App\Shared\Infrastructure\Outbox\OutboxRecorder;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\FakeEventProducer;
use Tests\Support\KafkaTopicProbe;
use Tests\Support\RecordingOperatorNotifier;

/**
 * Интеграционные тесты надёжной публикации событий (TZ 7.5).
 *
 * Главный сценарий: сохранили событие, запустили отправителя дважды подряд —
 * в Kafka ровно одно сообщение с ключом, равным номеру вакансии на hh.ru.
 */
final class OutboxPublisherTest extends IntegrationTestCase
{
    private LeaseClaimRepository $claims;

    private OutboxRecorder $recorder;

    private CorrelationContext $correlation;

    /**
     * Готовит репозиторий захвата и записывающего; очищает чужие неотправленные события.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->correlation = new CorrelationContext();
        $this->claims = new LeaseClaimRepository($this->connection);
        $this->recorder = new OutboxRecorder($this->connection, $this->correlation);
        $this->connection->executeStatement('DELETE FROM outbox_events');
    }

    /**
     * Двойной запуск отправителя даёт ровно одно сообщение в настоящем Kafka,
     * с ключом, телом события и заголовком сквозного номера.
     *
     * @return void
     */
    public function testDoubleRunProducesSingleKafkaMessage(): void
    {
        $brokers = $this->kafkaBrokers();
        $hhVacancyId = 'test-' . bin2hex(random_bytes(6));
        $probe = new KafkaTopicProbe($brokers, 'vacancy.parsed');
        $this->recordVacancyParsed($hhVacancyId);
        $publisher = new OutboxBatchPublisher(
            $this->claims,
            new KafkaEventProducer($brokers),
            new RecordingOperatorNotifier(),
            'publisher-test',
        );

        $firstRun = $publisher->publishPendingBatch();
        $secondRun = $publisher->publishPendingBatch();

        self::assertSame(1, $firstRun->publishedCount);
        self::assertSame(0, $secondRun->publishedCount);
        $messages = $probe->collectByKey($hhVacancyId, 5000);
        self::assertCount(1, $messages);
        // Тип payload в стабах PHPStan — string|null, в стабах Psalm — string: проверка нужна одному из анализаторов.
        /** @psalm-suppress RedundantCondition */
        self::assertIsString($messages[0]->payload);
        self::assertSame(['hhVacancyId' => $hhVacancyId], json_decode($messages[0]->payload, true, 512, JSON_THROW_ON_ERROR));
        self::assertSame($this->correlation->current(), $messages[0]->headers['correlation-id'] ?? null);
    }

    /**
     * Недоступный брокер не теряет событие: оно остаётся неотправленным с текстом ошибки.
     *
     * @return void
     */
    public function testBrokerFailureKeepsEventForRetry(): void
    {
        $this->recordVacancyParsed('777');
        $publisher = new OutboxBatchPublisher($this->claims, new FakeEventProducer(false), new RecordingOperatorNotifier(), 'publisher-test');

        $report = $publisher->publishPendingBatch();

        self::assertSame(0, $report->publishedCount);
        self::assertSame(1, $report->failedCount);
        self::assertSame(1, $this->claims->countUnpublished());
        self::assertSame('брокер недоступен', $this->fetchText('SELECT last_error FROM outbox_events'));
    }

    /**
     * После пятой неудачи событие паркуется и владельцу уходит уведомление, один раз.
     *
     * @return void
     */
    public function testFifthFailureParksEventAndNotifiesOwner(): void
    {
        $this->recordVacancyParsed('888');
        $this->connection->executeStatement(
            'UPDATE outbox_events SET attempts = :attempts',
            ['attempts' => LeaseClaimRepository::MAX_ATTEMPTS - 1],
        );
        $notifier = new RecordingOperatorNotifier();
        $publisher = new OutboxBatchPublisher($this->claims, new FakeEventProducer(false), $notifier, 'publisher-test');

        $report = $publisher->publishPendingBatch();
        $afterParking = $publisher->publishPendingBatch();

        self::assertSame(1, $report->parkedCount);
        self::assertSame(0, $afterParking->failedCount);
        self::assertCount(1, $notifier->notifications);
        self::assertStringContainsString('vacancy.parsed', $notifier->notifications[0]);
    }

    /**
     * Записывает событие «вакансия найдена» с указанным номером вакансии на hh.ru.
     *
     * @param string $hhVacancyId Номер вакансии на hh.ru (ключ сообщения)
     * @return void
     */
    private function recordVacancyParsed(string $hhVacancyId): void
    {
        $this->recorder->record(new OutboxEvent(
            'vacancy',
            Uuid::v7()->toRfc4122(),
            'vacancy.parsed',
            'vacancy.parsed',
            $hhVacancyId,
            ['hhVacancyId' => $hhVacancyId],
        ));
    }

    /**
     * Читает адрес брокера из окружения.
     *
     * @return string Адрес из KAFKA_BROKERS
     */
    private function kafkaBrokers(): string
    {
        $brokers = $_SERVER['KAFKA_BROKERS'] ?? null;
        self::assertIsString($brokers, 'KAFKA_BROKERS не задан');

        return $brokers;
    }
}
