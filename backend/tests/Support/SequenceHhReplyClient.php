<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Reply\Application\HhReplyClientInterface;
use App\Module\Reply\Application\HhReplyOutcome;
use App\Module\Reply\Application\HhReplyRequest;

/**
 * Заглушка hh.ru для сквозного теста: отдаёт заранее заданные исходы по очереди, последний повторяется; считает вызовы.
 */
final class SequenceHhReplyClient implements HhReplyClientInterface
{
    private int $calls = 0;

    /**
     * @param non-empty-list<HhReplyOutcome> $outcomes Исходы по порядку вызовов
     */
    public function __construct(private readonly array $outcomes)
    {
    }

    /**
     * Отдаёт следующий исход.
     *
     * @param HhReplyRequest $request Запрос (не используется)
     * @return HhReplyOutcome Исход
     */
    #[\Override]
    public function send(HhReplyRequest $request): HhReplyOutcome
    {
        $outcome = $this->outcomes[min($this->calls, count($this->outcomes) - 1)];
        ++$this->calls;

        return $outcome;
    }

    /**
     * Сколько раз вызывали hh.ru.
     *
     * @return int Число вызовов
     */
    public function callCount(): int
    {
        return $this->calls;
    }
}
