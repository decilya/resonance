<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MessageSourceInterface;
use RuntimeException;

/**
 * Источник сообщений, имитирующий гибель процесса между действием и подтверждением: первое подтверждение
 * бросает исключение, и цикл получателя обрывается так же, как оборвало бы его убийство процесса.
 */
final class CrashOnCommitMessageSource implements MessageSourceInterface
{
    private bool $crashed = false;

    /**
     * @param MessageSourceInterface $inner Настоящий (в памяти) источник, к которому уходят остальные вызовы
     */
    public function __construct(private readonly MessageSourceInterface $inner)
    {
    }

    /**
     * Читает сообщение из внутреннего источника.
     *
     * @param int $timeoutMilliseconds Сколько ждать
     * @return InboundMessage|null Сообщение либо null
     */
    #[\Override]
    public function poll(int $timeoutMilliseconds): ?InboundMessage
    {
        return $this->inner->poll($timeoutMilliseconds);
    }

    /**
     * Первое подтверждение «убивает процесс»: сообщение остаётся неподтверждённым.
     *
     * @param InboundMessage $message Сообщение
     * @return void
     * @throws RuntimeException При первом подтверждении
     */
    #[\Override]
    public function commit(InboundMessage $message): void
    {
        if (!$this->crashed) {
            $this->crashed = true;

            throw new RuntimeException('процесс убит до подтверждения');
        }
        $this->inner->commit($message);
    }

    /**
     * Откладывает сообщение во внутреннем источнике.
     *
     * @param InboundMessage $message Сообщение
     * @param int $notBefore Срок
     * @return void
     */
    #[\Override]
    public function deferUntil(InboundMessage $message, int $notBefore): void
    {
        $this->inner->deferUntil($message, $notBefore);
    }

    /**
     * Закрывает внутренний источник.
     *
     * @return void
     */
    #[\Override]
    public function close(): void
    {
        $this->inner->close();
    }
}
