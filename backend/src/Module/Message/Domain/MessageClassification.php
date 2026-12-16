<?php

declare(strict_types=1);

namespace App\Module\Message\Domain;

/**
 * Результат распознавания типа сообщения по правилам: тип и уверенность.
 */
final class MessageClassification
{
    /**
     * @param MessageType $type Распознанный тип
     * @param bool $confident true, если правила дали однозначный ответ; false — нужна модель
     */
    public function __construct(
        public readonly MessageType $type,
        public readonly bool $confident,
    ) {
    }
}
