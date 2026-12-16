<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MessageSourceInterface;
use App\Shared\Domain\ClockInterface;

/**
 * Источник сообщений в памяти для тестов получателя: очередь, подтверждения и отложенные сообщения со сроком.
 */
final class InMemoryMessageSource implements MessageSourceInterface
{
    /** @var list<InboundMessage> Очередь непрочитанных сообщений */
    private array $queue = [];

    /** @var list<array{message: InboundMessage, notBefore: int}> Отложенные сообщения */
    private array $deferred = [];

    /** @var list<InboundMessage> Подтверждённые сообщения в порядке подтверждения */
    public array $committed = [];

    public bool $closed = false;

    /**
     * @param ClockInterface $clock Часы для срока отложенных сообщений
     */
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    /**
     * Кладёт сообщение в очередь.
     *
     * @param InboundMessage $message Сообщение
     * @return void
     */
    public function push(InboundMessage $message): void
    {
        $this->queue[] = $message;
    }

    /**
     * Пуста ли очередь непрочитанных (отложенные не считаются).
     *
     * @return bool true, если читать больше нечего
     */
    public function isQueueEmpty(): bool
    {
        return $this->queue === [];
    }

    /**
     * Сколько сообщений отложено.
     *
     * @return int Число отложенных сообщений
     */
    public function deferredCount(): int
    {
        return count($this->deferred);
    }

    /**
     * Берёт отложенное сообщение с наступившим сроком, иначе следующее из очереди.
     *
     * @param int $timeoutMilliseconds Не используется
     * @return InboundMessage|null Сообщение либо null
     */
    #[\Override]
    public function poll(int $timeoutMilliseconds): ?InboundMessage
    {
        $now = $this->clock->now()->getTimestamp();
        foreach ($this->deferred as $index => $entry) {
            if ($entry['notBefore'] <= $now) {
                array_splice($this->deferred, $index, 1);

                return $entry['message'];
            }
        }

        return array_shift($this->queue);
    }

    /**
     * Запоминает подтверждение.
     *
     * @param InboundMessage $message Сообщение
     * @return void
     */
    #[\Override]
    public function commit(InboundMessage $message): void
    {
        $this->committed[] = $message;
    }

    /**
     * Откладывает сообщение до срока.
     *
     * @param InboundMessage $message Сообщение
     * @param int $notBefore Срок (unix-секунды)
     * @return void
     */
    #[\Override]
    public function deferUntil(InboundMessage $message, int $notBefore): void
    {
        $this->deferred[] = ['message' => $message, 'notBefore' => $notBefore];
    }

    /**
     * Помечает источник закрытым.
     *
     * @return void
     */
    #[\Override]
    public function close(): void
    {
        $this->closed = true;
    }
}
