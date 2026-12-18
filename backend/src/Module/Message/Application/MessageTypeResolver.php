<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

use App\Module\Message\Domain\MessageClassifier;
use App\Module\Message\Domain\MessageType;

/**
 * Определяет тип сообщения работодателя: сначала по правилам, а если правила не уверены — моделью.
 * Если и модель не уверена, получится «прочее».
 */
final readonly class MessageTypeResolver
{
    /**
     * @param MessageClassifier $ruleClassifier Распознавание по правилам
     * @param AiMessageClassifierInterface $aiClassifier Распознавание моделью при неуверенности правил
     */
    public function __construct(
        private MessageClassifier $ruleClassifier,
        private AiMessageClassifierInterface $aiClassifier,
    ) {
    }

    /**
     * Определяет тип сообщения.
     *
     * @param string $messageText Текст сообщения
     * @return MessageType Тип сообщения
     */
    public function resolve(string $messageText): MessageType
    {
        $classification = $this->ruleClassifier->classify($messageText);

        return $classification->confident ? $classification->type : $this->aiClassifier->classify($messageText);
    }
}
