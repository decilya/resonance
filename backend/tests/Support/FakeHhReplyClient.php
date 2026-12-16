<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Reply\Application\HhReplyClientInterface;
use App\Module\Reply\Application\HhReplyOutcome;
use App\Module\Reply\Application\HhReplyRequest;

/**
 * Клиент отправки откликов для тестов: возвращает заданный исход и считает обращения.
 */
final class FakeHhReplyClient implements HhReplyClientInterface
{
    public int $callCount = 0;

    /**
     * @param HhReplyOutcome $outcome Исход, который «вернёт hh.ru»
     */
    public function __construct(private readonly HhReplyOutcome $outcome)
    {
    }

    /**
     * Запоминает обращение и возвращает заданный исход.
     *
     * @param HhReplyRequest $request Запрос
     * @return HhReplyOutcome Заданный исход
     */
    #[\Override]
    public function send(HhReplyRequest $request): HhReplyOutcome
    {
        ++$this->callCount;

        return $this->outcome;
    }
}
