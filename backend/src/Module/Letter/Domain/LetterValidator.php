<?php

declare(strict_types=1);

namespace App\Module\Letter\Domain;

/**
 * Проверяет готовое письмо по списку из ТЗ (раздел 14, «Проверка готового письма»):
 * запрещённые обороты, тире, число предложений 3–6, разметка, кодовое слово, фразы о недостающем опыте.
 */
final class LetterValidator
{
    /** Наименьшее допустимое число предложений. */
    private const int MIN_SENTENCES = 3;

    /** Наибольшее допустимое число предложений. */
    private const int MAX_SENTENCES = 6;

    /**
     * Запрещённые обороты в виде выражений по тексту в нижнем регистре с «е» вместо «ё»
     * и одинарными пробелами. Род («рад/рада», «готов/готова») учтён необязательным окончанием.
     */
    private const array FORBIDDEN_PHRASE_PATTERNS = [
        'спасибо за внимание',
        'с уважением',
        'буду рад[а]? обсудить',
        'готов[а]? ответить на (?:любые )?вопросы',
        'если у вас есть (?:другие )?вопросы',
        'если возникнут вопросы',
        'если смогу чем-то помочь',
        'жду вашего ответа',
        'надеюсь на положительный ответ',
        'буду признател(?:ен|ьна) за ответ',
        'заранее благодарю',
        'меня заинтересовала ваша вакансия',
    ];

    /** Фразы о недостающем опыте: письмо пишет только о совпадениях. */
    private const array MISSING_EXPERIENCE_PATTERNS = [
        'нет опыта',
        'не работал[а]?',
        'в резюме не указано',
    ];

    /**
     * Проверяет письмо.
     *
     * @param string $letterText Текст письма, полученный от модели
     * @param string|null $codeWord Кодовое слово вакансии; null, если вакансия его не требует
     * @return LetterValidation Нормализованный текст и список замечаний
     */
    public function validate(string $letterText, ?string $codeWord): LetterValidation
    {
        // Длинное и среднее тире не нарушение, а косметика: заменяем на дефис.
        $text = str_replace(['—', '–'], '-', trim($letterText));
        $comparableText = $this->toComparableForm($text);

        $violations = [];
        foreach ($this->findMatches(self::FORBIDDEN_PHRASE_PATTERNS, $comparableText) as $phrase) {
            $violations[] = sprintf('Запрещённый оборот: «%s»', $phrase);
        }
        foreach ($this->findMatches(self::MISSING_EXPERIENCE_PATTERNS, $comparableText) as $phrase) {
            $violations[] = sprintf('Фраза о недостающем опыте: «%s»', $phrase);
        }

        $sentenceCount = $this->countSentences($text);
        if ($sentenceCount < self::MIN_SENTENCES || $sentenceCount > self::MAX_SENTENCES) {
            $violations[] = sprintf('Предложений должно быть от %d до %d, сейчас %d', self::MIN_SENTENCES, self::MAX_SENTENCES, $sentenceCount);
        }
        if (preg_match('/[#*`\[\]]/u', $text) === 1) {
            $violations[] = 'Запрещены знаки разметки: # * ` [ ]';
        }
        // Кодовое слово — анти-спам проверка работодателя, поэтому ищем его в точности, с регистром.
        if ($codeWord !== null && !str_contains($text, $codeWord)) {
            $violations[] = sprintf('В письме нет кодового слова «%s»', $codeWord);
        }

        return new LetterValidation($text, $violations);
    }

    /**
     * Приводит текст к виду для поиска оборотов: нижний регистр, «е» вместо «ё», одинарные пробелы.
     *
     * @param string $text Исходный текст
     * @return string Текст для сравнения
     */
    private function toComparableForm(string $text): string
    {
        $lowercaseText = str_replace('ё', 'е', mb_strtolower($text));

        return preg_replace('/\s+/u', ' ', $lowercaseText) ?? $lowercaseText;
    }

    /**
     * Находит в тексте все фразы из списка выражений.
     *
     * @param list<string> $patterns Выражения без разделителей
     * @param string $comparableText Текст в сравнимом виде
     * @return list<string> Найденные фразы так, как они записаны в тексте
     */
    private function findMatches(array $patterns, string $comparableText): array
    {
        $found = [];
        foreach ($patterns as $pattern) {
            if (preg_match('/' . $pattern . '/u', $comparableText, $matches) === 1) {
                $found[] = $matches[0];
            }
        }

        return $found;
    }

    /**
     * Считает предложения: части текста, разделённые знаком конца (. ! ? …), пробелом и заглавной буквой.
     *
     * @param string $text Текст письма
     * @return int Число предложений
     */
    private function countSentences(string $text): int
    {
        // Конец предложения — знак конца, пробел и заглавная буква (или открывающая кавычка). Так «т.д. и т.п.»,
        // «5 млн. руб.» и «3.5» (после точки строчная буква или нет пробела) не режут письмо на ложные предложения.
        $sentences = preg_split('/(?<=[.!?…])\s+(?=[\p{Lu}«"“])/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return $sentences === false ? 0 : count($sentences);
    }
}
