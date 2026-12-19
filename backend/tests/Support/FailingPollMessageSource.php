<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MessageSourceInterface;
use RuntimeException;

/**
 * Источник сообщений, у которого чтение всегда падает ошибкой брокера.
 */
final class FailingPollMessageSource implements MessageSourceInterface
{
    public bool $closed = false;

    /**
     * @param int $timeoutMilliseconds Не используется
     * @return never
     * @throws RuntimeException Всегда
     */
    #[\Override]
    public function poll(int $timeoutMilliseconds): never
    {
        throw new RuntimeException('Ошибка чтения из Kafka: broker transport failure');
    }

    /**
     * @param InboundMessage $message Не используется
     * @return void
     */
    #[\Override]
    public function commit(InboundMessage $message): void
    {
    }

    /**
     * @param InboundMessage $message Не используется
     * @param int $notBefore Не используется
     * @return void
     */
    #[\Override]
    public function deferUntil(InboundMessage $message, int $notBefore): void
    {
    }

    /**
     * Запоминает закрытие.
     *
     * @return void
     */
    #[\Override]
    public function close(): void
    {
        $this->closed = true;
    }
}
