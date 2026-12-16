<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;

/**
 * Записывающий исходящих событий для unit-тестов: складывает события в список.
 */
final class RecordingOutboxRecorder implements OutboxRecorderInterface
{
    /** @var list<OutboxEvent> */
    public array $events = [];

    /**
     * Запоминает событие.
     *
     * @param OutboxEvent $event Событие к публикации
     * @return void
     */
    #[\Override]
    public function record(OutboxEvent $event): void
    {
        $this->events[] = $event;
    }
}
