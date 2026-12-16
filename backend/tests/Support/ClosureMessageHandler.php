<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Application\Messaging\ConsumeOutcome;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MessageHandlerInterface;
use Closure;

/**
 * Обработчик сообщений для тестов: поведение задаётся замыканием, вызовы запоминаются.
 */
final class ClosureMessageHandler implements MessageHandlerInterface
{
    /** @var list<InboundMessage> Сообщения, дошедшие до обработчика */
    public array $handled = [];

    /**
     * @param string $topic Топик обработчика
     * @param Closure(InboundMessage): ConsumeOutcome $behaviour Что делать с сообщением
     */
    public function __construct(
        private readonly string $topic,
        private readonly Closure $behaviour,
    ) {
    }

    /**
     * Топик обработчика.
     *
     * @return string Имя топика
     */
    #[\Override]
    public function topic(): string
    {
        return $this->topic;
    }

    /**
     * Запоминает сообщение и выполняет заданное поведение.
     *
     * @param InboundMessage $message Сообщение
     * @return ConsumeOutcome Итог
     */
    #[\Override]
    public function handle(InboundMessage $message): ConsumeOutcome
    {
        $this->handled[] = $message;

        return ($this->behaviour)($message);
    }
}
