<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Kafka;

use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MessageSourceInterface;
use App\Shared\Domain\ClockInterface;
use RdKafka\Conf;
use RdKafka\KafkaConsumer;
use RdKafka\Message;
use RdKafka\TopicPartition;
use RuntimeException;

/**
 * Источник сообщений на librdkafka (TZ 5.3): автоподтверждение выключено, подтверждает только вызывающий
 * после выполненного действия; перераспределение разделов постепенное (cooperative-sticky).
 *
 * Отложенное сообщение хранится в памяти, а его раздел приостанавливается: следующие сообщения раздела
 * не читаются, пока срок не придёт. Позиция группы при этом не двигается, поэтому при падении процесса
 * сообщение прочитается заново.
 */
final class RdKafkaMessageSource implements MessageSourceInterface
{
    private KafkaConsumer $consumer;

    /** @var array<string, array{message: InboundMessage, notBefore: int}> Отложенные сообщения по «топик:раздел» */
    private array $deferred = [];

    /**
     * @param string $brokers Адреса брокеров через запятую
     * @param string $groupId Имя группы получателей
     * @param list<string> $topics Топики группы
     * @param ClockInterface $clock Часы для срока отложенных сообщений
     */
    public function __construct(
        string $brokers,
        string $groupId,
        array $topics,
        private readonly ClockInterface $clock,
    ) {
        $conf = new Conf();
        $conf->set('metadata.broker.list', $brokers);
        $conf->set('group.id', $groupId);
        $conf->set('enable.auto.commit', 'false');
        $conf->set('auto.offset.reset', 'earliest');
        $conf->set('partition.assignment.strategy', 'cooperative-sticky');
        // Обработка письма может занимать до двух минут: интервал между чтениями должен быть заметно больше.
        $conf->set('max.poll.interval.ms', '600000');
        // При cooperative-sticky закрытый получатель не покидает группу мгновенно: его место освобождается по истечении
        // таймаута сессии (проверено опытом против Kafka 3.9). Короткий таймаут — быстрая передача разделов после остановки.
        $conf->set('session.timeout.ms', '10000');

        $this->consumer = new KafkaConsumer($conf);
        $this->consumer->subscribe($topics);
    }

    /**
     * Берёт отложенное сообщение, если его срок пришёл, иначе читает новое.
     *
     * @param int $timeoutMilliseconds Сколько ждать сообщения
     * @return InboundMessage|null Сообщение либо null, если за время ожидания ничего нет
     * @throws RuntimeException При ошибке брокера, кроме «пока пусто» и конца раздела
     */
    #[\Override]
    public function poll(int $timeoutMilliseconds): ?InboundMessage
    {
        $due = $this->takeDueDeferred();
        if ($due !== null) {
            return $due;
        }

        $message = $this->consumer->consume($timeoutMilliseconds);
        if ($message->err === RD_KAFKA_RESP_ERR__TIMED_OUT || $message->err === RD_KAFKA_RESP_ERR__PARTITION_EOF) {
            return null;
        }
        if ($message->err !== RD_KAFKA_RESP_ERR_NO_ERROR) {
            throw new RuntimeException('Ошибка чтения из Kafka: ' . $message->errstr());
        }

        return $this->toInbound($message);
    }

    /**
     * Подтверждает сообщение: позиция группы сдвигается за него.
     *
     * @param InboundMessage $message Обработанное сообщение
     * @return void
     */
    #[\Override]
    public function commit(InboundMessage $message): void
    {
        $this->consumer->commit([new TopicPartition($message->topic, $message->partition, $message->offset + 1)]);
    }

    /**
     * Откладывает сообщение и приостанавливает его раздел.
     *
     * @param InboundMessage $message Сообщение, обрабатывать которое рано
     * @param int $notBefore Момент возврата (unix-секунды)
     * @return void
     */
    #[\Override]
    public function deferUntil(InboundMessage $message, int $notBefore): void
    {
        $this->deferred[$this->partitionKey($message)] = ['message' => $message, 'notBefore' => $notBefore];
        $this->consumer->pausePartitions([new TopicPartition($message->topic, $message->partition)]);
    }

    /**
     * Закрывает потребителя: разделы отдаются группе.
     *
     * @return void
     */
    #[\Override]
    public function close(): void
    {
        $this->consumer->close();
    }

    /**
     * Достаёт отложенное сообщение с наступившим сроком и возобновляет его раздел.
     *
     * @return InboundMessage|null Сообщение либо null, если срок ни у кого не пришёл
     */
    private function takeDueDeferred(): ?InboundMessage
    {
        $now = $this->clock->now()->getTimestamp();
        foreach ($this->deferred as $partitionKey => $entry) {
            if ($entry['notBefore'] <= $now) {
                unset($this->deferred[$partitionKey]);
                $this->consumer->resumePartitions([new TopicPartition($entry['message']->topic, $entry['message']->partition)]);

                return $entry['message'];
            }
        }

        return null;
    }

    /**
     * Ключ отложенного сообщения: у раздела одновременно может быть одно.
     *
     * @param InboundMessage $message Сообщение
     * @return string Ключ «топик:раздел»
     */
    private function partitionKey(InboundMessage $message): string
    {
        return $message->topic . ':' . $message->partition;
    }

    /**
     * Превращает сообщение librdkafka в доменное.
     *
     * @param Message $message Сообщение брокера
     * @return InboundMessage Сообщение для получателя
     *
     * Стабы php-rdkafka у Psalm и PHPStan расходятся в допустимости null у полей сообщения: приведения нужны одному из них.
     * @psalm-suppress PossiblyNullIterator
     * @psalm-suppress RedundantCast
     */
    private function toInbound(Message $message): InboundMessage
    {
        $headers = [];
        foreach ($message->headers as $name => $value) {
            $headers[(string) $name] = $value;
        }

        return new InboundMessage(
            (string) $message->topic_name,
            $message->partition,
            $message->offset,
            (string) $message->key,
            (string) $message->payload,
            $headers,
        );
    }
}
