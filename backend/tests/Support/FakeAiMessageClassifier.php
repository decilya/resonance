<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Message\Application\AiMessageClassifierInterface;
use App\Module\Message\Domain\MessageType;

/**
 * Классификатор моделью для тестов: возвращает заданный тип и считает вызовы.
 */
final class FakeAiMessageClassifier implements AiMessageClassifierInterface
{
    public int $callCount = 0;

    /**
     * @param MessageType $answer Тип, который «определит модель»
     */
    public function __construct(private readonly MessageType $answer)
    {
    }

    /**
     * Запоминает вызов и отдаёт заданный тип.
     *
     * @param string $messageText Текст сообщения
     * @return MessageType Заданный тип
     */
    #[\Override]
    public function classify(string $messageText): MessageType
    {
        ++$this->callCount;

        return $this->answer;
    }
}
