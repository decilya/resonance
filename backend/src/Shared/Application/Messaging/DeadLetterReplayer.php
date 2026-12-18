<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

use App\Shared\Domain\EventProducerInterface;
use App\Shared\Domain\EventPublishFailedException;

/**
 * Переигрывает очередь необработанных (TZ 5.4): читает сообщения, возвращает их в исходный топик с первой попыткой
 * и подтверждает только после того, как брокер принял копию. Если отправка не удалась, сообщение остаётся в очереди.
 *
 * Переигрывать имеет смысл после устранения причины неудачи. Повторная обработка безопасна: действия идемпотентны.
 */
final class DeadLetterReplayer
{
    /** Сколько ждать сообщения за одно чтение, миллисекунд: первое чтение включает вступление в группу. */
    private const int POLL_TIMEOUT_MS = 3000;

    /** Заголовки, описывающие прежние неудачи: в исходный топик они не возвращаются. */
    private const array FAILURE_HEADERS = [
        InboundMessage::HEADER_NOT_BEFORE,
        InboundMessage::HEADER_SOURCE_TOPIC,
        'error-code',
        'error-text',
    ];

    /**
     * @param EventProducerInterface $producer Отправитель в Kafka (с подтверждением всеми копиями)
     */
    public function __construct(private readonly EventProducerInterface $producer)
    {
    }

    /**
     * Возвращает в исходные топики все сообщения очереди, пока она не опустеет.
     *
     * @param MessageSourceInterface $source Источник сообщений очереди необработанных
     * @param int $maxIdlePolls Сколько пустых чтений подряд считать концом очереди
     * @return ReplayReport Сколько сообщений возвращено и сколько пропущено
     * @throws EventPublishFailedException Если брокер не подтвердил отправку (сообщение остаётся неподтверждённым)
     */
    public function replay(MessageSourceInterface $source, int $maxIdlePolls): ReplayReport
    {
        $replayedCount = 0;
        $skippedCount = 0;
        $idlePolls = 0;

        try {
            while ($idlePolls < $maxIdlePolls) {
                $message = $source->poll(self::POLL_TIMEOUT_MS);
                if ($message === null) {
                    ++$idlePolls;
                    continue;
                }
                $idlePolls = 0;

                $sourceTopic = $message->headers[InboundMessage::HEADER_SOURCE_TOPIC] ?? '';
                if ($sourceTopic === '') {
                    ++$skippedCount;
                } else {
                    $this->producer->send($sourceTopic, $message->key, $message->body, $this->freshHeaders($message));
                    ++$replayedCount;
                }
                $source->commit($message);
            }
        } finally {
            $source->close();
        }

        return new ReplayReport($replayedCount, $skippedCount);
    }

    /**
     * Заголовки для возвращаемого сообщения: попытка первая, следы прошлых неудач сняты, история и сквозной номер сохранены.
     *
     * @param InboundMessage $message Сообщение из очереди необработанных
     * @return array<string, string> Заголовки
     */
    private function freshHeaders(InboundMessage $message): array
    {
        $headers = array_diff_key($message->headers, array_flip(self::FAILURE_HEADERS));
        $headers[InboundMessage::HEADER_ATTEMPT] = '1';

        return $headers;
    }
}
