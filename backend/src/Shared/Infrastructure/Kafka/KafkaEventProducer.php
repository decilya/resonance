<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Kafka;

use App\Shared\Domain\EventProducerInterface;
use App\Shared\Domain\EventPublishFailedException;
use RdKafka\Conf;
use RdKafka\Producer;

/**
 * Отправитель в Kafka с защитой от дублей и подтверждением от всех копий раздела (TZ 5.3).
 *
 * Включены идемпотентный режим и acks=all. Отправка синхронная: метод возвращается
 * только после отчёта о доставке, иначе событие нельзя было бы честно пометить отправленным.
 */
final class KafkaEventProducer implements EventProducerInterface
{
    /** Сколько ждать подтверждения доставки, миллисекунд. */
    private const int DELIVERY_TIMEOUT_MS = 10000;

    private ?Producer $producer = null;

    private readonly DeliveryTracker $deliveries;

    /**
     * @param string $brokers Адреса брокеров через запятую, например kafka:9092
     */
    public function __construct(private readonly string $brokers)
    {
        $this->deliveries = new DeliveryTracker();
    }

    /**
     * Отправляет сообщение и ждёт отчёта о доставке.
     *
     * @param string $topic Топик
     * @param string $key Ключ сообщения
     * @param string $body Тело сообщения
     * @param array<string, string> $headers Заголовки
     * @return void
     * @throws EventPublishFailedException Если доставка не подтверждена
     */
    #[\Override]
    public function send(string $topic, string $key, string $body, array $headers): void
    {
        $producer = $this->connectedProducer();
        // Метка связывает отчёт о доставке с этим сообщением: после таймаута прошлой отправки чужой отчёт не примется за наш.
        $opaque = bin2hex(random_bytes(8));
        $this->deliveries->expectReport($opaque);

        // Стабы Psalm знают у producev шесть параметров, а в php-rdkafka 6 седьмой — opaque.
        /** @psalm-suppress TooManyArguments */
        $producer->newTopic($topic)->producev(RD_KAFKA_PARTITION_UA, 0, $body, $key, $headers, (int) floor(microtime(true) * 1000.0), $opaque);
        $producer->poll(0);
        $producer->flush(self::DELIVERY_TIMEOUT_MS);

        $failureReason = $this->deliveries->failureReason();
        if ($failureReason !== null) {
            throw new EventPublishFailedException(sprintf('Kafka не подтвердила доставку в %s: %s', $topic, $failureReason));
        }
    }

    /**
     * Создаёт клиента при первой отправке и переиспользует дальше.
     *
     * @return Producer Настроенный клиент
     */
    private function connectedProducer(): Producer
    {
        if ($this->producer !== null) {
            return $this->producer;
        }

        $conf = new Conf();
        $conf->set('metadata.broker.list', $this->brokers);
        $conf->set('enable.idempotence', 'true');
        $conf->set('acks', 'all');
        $conf->set('message.timeout.ms', (string) self::DELIVERY_TIMEOUT_MS);
        $conf->setDrMsgCb(function (Producer $producer, \RdKafka\Message $message): void {
            $this->deliveries->recordReport($message);
        });

        $this->producer = new Producer($conf);

        return $this->producer;
    }
}
