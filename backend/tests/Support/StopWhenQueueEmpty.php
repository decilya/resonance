<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Application\Messaging\StopSignalInterface;

/**
 * Сигнал остановки для тестов: просит остановиться, когда очередь источника прочитана до конца.
 */
final class StopWhenQueueEmpty implements StopSignalInterface
{
    /**
     * @param InMemoryMessageSource $source Источник, за очередью которого следим
     */
    public function __construct(private readonly InMemoryMessageSource $source)
    {
    }

    /**
     * Остановиться, если читать больше нечего.
     *
     * @return bool true при пустой очереди
     */
    #[\Override]
    public function shouldStop(): bool
    {
        return $this->source->isQueueEmpty();
    }
}
