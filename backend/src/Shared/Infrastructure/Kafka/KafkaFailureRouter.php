<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Kafka;

use App\Shared\Application\Messaging\FailureRouterInterface;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Domain\ClockInterface;
use App\Shared\Domain\EventProducerInterface;
use App\Shared\Infrastructure\Logging\TextScrubber;

/**
 * Запись неудач в Kafka (TZ 5.4): топик повторов один, уровень паузы живёт в заголовках, а не в имени топика;
 * необработанные сообщения уходят в очередь своего конвейера с историей попыток.
 */
final class KafkaFailureRouter implements FailureRouterInterface
{
    /** Заголовок: код ошибки (имя исключения или причина кратко). */
    public const HEADER_ERROR_CODE = 'error-code';

    /** Заголовок: текст ошибки без секретов. */
    public const HEADER_ERROR_TEXT = 'error-text';

    /** Заголовок: история попыток в виде JSON-списка. */
    public const HEADER_ATTEMPT_HISTORY = 'attempt-history';

    /** Наибольшая длина текста ошибки в заголовке, знаков. */
    private const MAX_ERROR_TEXT_LENGTH = 500;

    /**
     * @param EventProducerInterface $producer Отправитель в Kafka (с подтверждением всеми копиями)
     * @param ClockInterface $clock Часы
     * @param TextScrubber $scrubber Очистка текста ошибки от секретов
     * @param string $retryTopic Топик повторов
     * @param array<string, string> $deadLetterTopicBySource Очередь необработанных по исходному топику
     */
    public function __construct(
        private readonly EventProducerInterface $producer,
        private readonly ClockInterface $clock,
        private readonly TextScrubber $scrubber,
        private readonly string $retryTopic,
        private readonly array $deadLetterTopicBySource,
    ) {
    }

    /**
     * Пишет сообщение в топик повторов.
     *
     * @param InboundMessage $message Сообщение, которое нужно повторить
     * @param int $nextAttempt Номер следующей попытки
     * @param int $delaySeconds Пауза до следующей попытки
     * @param string $reason Причина повтора
     * @return void
     */
    #[\Override]
    public function publishRetry(InboundMessage $message, int $nextAttempt, int $delaySeconds, string $reason): void
    {
        $now = $this->clock->now()->getTimestamp();
        $headers = $this->failureHeaders($message, $reason, $now) + [
            InboundMessage::HEADER_ATTEMPT => (string) $nextAttempt,
            InboundMessage::HEADER_NOT_BEFORE => (string) ($now + max(0, $delaySeconds)),
            InboundMessage::HEADER_SOURCE_TOPIC => $message->sourceTopic(),
        ];

        $this->producer->send($this->retryTopic, $message->key, $message->body, array_replace($message->headers, $headers));
    }

    /**
     * Пишет сообщение в очередь необработанных его конвейера.
     *
     * @param InboundMessage $message Сообщение, которое не удалось обработать
     * @param string $reason Причина
     * @return string Топик очереди; пустая строка, если для исходного топика очереди нет
     */
    #[\Override]
    public function publishDeadLetter(InboundMessage $message, string $reason): string
    {
        $deadLetterTopic = $this->deadLetterTopicBySource[$message->sourceTopic()] ?? '';
        if ($deadLetterTopic === '') {
            return '';
        }

        $headers = $this->failureHeaders($message, $reason, $this->clock->now()->getTimestamp()) + [
            InboundMessage::HEADER_SOURCE_TOPIC => $message->sourceTopic(),
        ];
        $this->producer->send($deadLetterTopic, $message->key, $message->body, array_replace($message->headers, $headers));

        return $deadLetterTopic;
    }

    /**
     * Заголовки об ошибке и обновлённая история попыток.
     *
     * @param InboundMessage $message Сообщение
     * @param string $reason Причина неудачи
     * @param int $now Текущий момент (unix-секунды)
     * @return array<string, string> Заголовки ошибки и истории
     */
    private function failureHeaders(InboundMessage $message, string $reason, int $now): array
    {
        $errorText = mb_substr($this->scrubber->scrub($reason), 0, self::MAX_ERROR_TEXT_LENGTH);

        return [
            self::HEADER_ERROR_CODE => mb_substr($errorText, 0, 100),
            self::HEADER_ERROR_TEXT => $errorText,
            self::HEADER_ATTEMPT_HISTORY => $this->appendHistory($message, $now, $errorText),
        ];
    }

    /**
     * Дописывает в историю попыток запись о только что неудачной попытке.
     *
     * @param InboundMessage $message Сообщение (в заголовке может быть прежняя история)
     * @param int $now Момент неудачи (unix-секунды)
     * @param string $errorText Причина
     * @return string История в JSON
     */
    private function appendHistory(InboundMessage $message, int $now, string $errorText): string
    {
        $previous = json_decode($message->headers[self::HEADER_ATTEMPT_HISTORY] ?? '[]', true);
        $history = is_array($previous) ? $previous : [];
        $history[] = ['attempt' => $message->attempt(), 'at' => $now, 'error' => $errorText];

        return json_encode($history, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
