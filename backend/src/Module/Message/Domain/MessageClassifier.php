<?php

declare(strict_types=1);

namespace App\Module\Message\Domain;

/**
 * Распознаёт тип сообщения работодателя по набору образцов (TZ 8.8.3).
 *
 * Ответ однозначен, только если совпал ровно один тип. Если не совпало ничего
 * или совпало несколько типов сразу, правила честно сообщают «не уверен» —
 * дальше решает языковая модель.
 */
final class MessageClassifier
{
    /**
     * Образцы по типам. Текст сравнивается в нижнем регистре, «е» вместо «ё», одинарные пробелы.
     * Вопрос отдельного образца не имеет: это знак «?» при отсутствии любых других признаков.
     */
    private const array PATTERNS_BY_TYPE = [
        'test' => ['тестов(?:ое|ую|ая|ый) (?:задани|задач)', 'пройдите тест', 'выполните тест'],
        'survey' => ['анкет', 'заполните форму', 'пройдите опрос', 'ответьте на вопросы ниже'],
        'rejection' => ['к сожалению', 'не готовы предложить', 'выбрали другого кандидата', 'вакансия закрыта', 'позиция закрыта', 'вынуждены отказать', 'отказать вам'],
        'invitation' => [
            'приглашаем (?:вас )?на (?:собеседование|интервью|встречу)',
            'приглашение на (?:собеседование|интервью)',
            'назнач(?:им|ить) (?:собеседование|интервью|встречу)',
            'хотим пригласить', 'пригласить вас', 'приглашаем вас',
        ],
    ];

    /**
     * Распознаёт тип сообщения.
     *
     * @param string $messageText Текст сообщения
     * @return MessageClassification Тип и признак уверенности
     */
    public function classify(string $messageText): MessageClassification
    {
        $comparableText = preg_replace('/\s+/u', ' ', str_replace('ё', 'е', mb_strtolower($messageText))) ?? '';

        $matchedTypes = [];
        foreach (self::PATTERNS_BY_TYPE as $typeName => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match('/' . $pattern . '/u', $comparableText) === 1) {
                    $matchedTypes[] = MessageType::from($typeName);
                    break;
                }
            }
        }

        if (count($matchedTypes) === 1) {
            return new MessageClassification($matchedTypes[0], true);
        }
        if ($matchedTypes === [] && str_contains($comparableText, '?')) {
            return new MessageClassification(MessageType::Question, true);
        }

        return new MessageClassification(MessageType::Other, false);
    }
}
