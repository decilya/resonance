<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\Domain;

use App\Module\Letter\Domain\LetterPrompt;
use App\Module\Letter\Domain\LetterTone;
use App\Module\Letter\Domain\PromptBuilder;
use PHPUnit\Framework\TestCase;
use Tests\Support\VacancyFactory;

/**
 * Тесты сборки задания для модели (TZ 8.6.1, 8.6.3).
 */
final class PromptBuilderTest extends TestCase
{
    /**
     * Пустое основное задание заменяется заводским текстом (TZ 14).
     *
     * @return void
     */
    public function testEmptySystemPromptFallsBackToFactoryText(): void
    {
        $prompt = (new PromptBuilder())->build('', '', LetterTone::BusinessNatural, 'Резюме', VacancyFactory::create(), []);

        self::assertSame(LetterPrompt::DEFAULT, $prompt->systemMessage);
    }

    /**
     * Свой текст владельца и дополнительные указания идут в системное сообщение.
     *
     * @return void
     */
    public function testOwnPromptAndInstructionsAreUsed(): void
    {
        $prompt = (new PromptBuilder())->build('Пиши коротко.', 'Упомяни Kafka.', LetterTone::BusinessNatural, 'Резюме', VacancyFactory::create(), []);

        self::assertStringContainsString('Пиши коротко.', $prompt->systemMessage);
        self::assertStringContainsString('Упомяни Kafka.', $prompt->systemMessage);
        self::assertStringNotContainsString(LetterPrompt::DEFAULT, $prompt->systemMessage);
    }

    /**
     * В сообщение пользователя входят резюме, вакансия, тон и кодовое слово отдельным полем.
     *
     * @return void
     */
    public function testUserMessageHasResumeVacancyToneAndCodeWord(): void
    {
        $vacancy = VacancyFactory::create(description: 'Нужен Symfony', title: 'Backend-разработчик')->withCodeWord('Радуга');

        $prompt = (new PromptBuilder())->build('', '', LetterTone::Friendly, 'Пять лет PHP', $vacancy, []);

        self::assertStringContainsString('Пять лет PHP', $prompt->userMessage);
        self::assertStringContainsString('Backend-разработчик', $prompt->userMessage);
        self::assertStringContainsString('Нужен Symfony', $prompt->userMessage);
        self::assertStringContainsString('Кодовое слово: Радуга', $prompt->userMessage);
        self::assertStringContainsString(LetterTone::Friendly->instruction(), $prompt->userMessage);
    }

    /**
     * Без кодового слова поле не добавляется, а замечания предыдущей попытки передаются модели.
     *
     * @return void
     */
    public function testNoCodeWordLineAndRemarksAreIncluded(): void
    {
        $prompt = (new PromptBuilder())->build('', '', LetterTone::BusinessNatural, 'Резюме', VacancyFactory::create(), ['Запрещённый оборот: «с уважением»']);

        self::assertStringNotContainsString('Кодовое слово', $prompt->userMessage);
        self::assertStringContainsString('Запрещённый оборот: «с уважением»', $prompt->userMessage);
    }

    /**
     * Неизвестный тон — ошибка настройки, а не молчаливая подмена.
     *
     * @return void
     */
    public function testUnknownToneIsRejected(): void
    {
        $this->expectException(\ValueError::class);

        LetterTone::from('sarcastic');
    }
}
