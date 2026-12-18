<?php

declare(strict_types=1);

namespace App\Module\Letter\Domain;

use App\Module\Vacancy\Domain\Vacancy;

/**
 * Собирает задание для модели из основного текста, указаний владельца, резюме,
 * вакансии, тона и кодового слова (TZ 8.6.1).
 *
 * Контакты владельца сюда намеренно не попадают: их нет среди параметров (TZ 8.6.2).
 */
final class PromptBuilder
{
    /** Сколько знаков описания вакансии отдаём модели. */
    private const int DESCRIPTION_LIMIT_CHARACTERS = 6000;

    /**
     * Собирает системное сообщение и сообщение пользователя.
     *
     * @param string $systemPrompt Основное задание владельца; пустое — заводское
     * @param string $aiInstructions Дополнительные указания владельца
     * @param LetterTone $tone Тон письма
     * @param string $resumeText Текст резюме кандидата
     * @param Vacancy $vacancy Вакансия, на которую пишем
     * @param list<string> $remarks Замечания проверки к прошлому варианту; пусто при первой попытке
     * @return LetterPromptMessages Готовое задание
     */
    public function build(
        string $systemPrompt,
        string $aiInstructions,
        LetterTone $tone,
        string $resumeText,
        Vacancy $vacancy,
        array $remarks,
    ): LetterPromptMessages {
        $systemMessage = trim($systemPrompt) === '' ? LetterPrompt::DEFAULT : trim($systemPrompt);
        if (trim($aiInstructions) !== '') {
            $systemMessage .= "\n\nДополнительные указания владельца:\n" . trim($aiInstructions);
        }

        $userSections = [
            $tone->instruction(),
            "Резюме кандидата:\n" . $resumeText,
            sprintf(
                "Вакансия: %s\nКомпания: %s\nОписание:\n%s",
                $vacancy->title,
                $vacancy->companyName ?? 'не указана',
                mb_substr($vacancy->description, 0, self::DESCRIPTION_LIMIT_CHARACTERS),
            ),
        ];
        // Кодовое слово передаётся отдельным полем, чтобы модель не потеряла его в тексте вакансии.
        if ($vacancy->codeWord !== null) {
            $userSections[] = 'Кодовое слово: ' . $vacancy->codeWord . ' (включи в письмо точно как написано)';
        }
        if ($remarks !== []) {
            $userSections[] = "Замечания к прошлому варианту, исправь их:\n- " . implode("\n- ", $remarks);
        }

        return new LetterPromptMessages($systemMessage, implode("\n\n", $userSections));
    }
}
