<?php

declare(strict_types=1);

namespace Tests\Unit\Docs;

use App\Module\Letter\Domain\LetterPrompt;
use PHPUnit\Framework\TestCase;

/**
 * Тесты для промпта как кода (Prompt-as-Code).
 *
 * Проверяет, что:
 * - Файл docs/prompts/system-letter.md существует
 * - Тело промпта в файле совпадает с константой LetterPrompt::DEFAULT
 * - Запрещённые фразы присутствуют в промпте (контроль целостности)
 *
 * Это гарантирует, что код и документация не рассинхронизируются.
 */
final class PromptAsCodeTest extends TestCase
{
    /**
     * Проверяет, что тело промпта в файле совпадает с константой в коде.
     *
     * @return void
     */
    public function testFileBodyMatchesCodeConstant(): void
    {
        // Arrange: путь к файлу промпта (4 уровня вверх от тестов: Tests/Unit/Docs -> корень)
        $file = dirname(__DIR__, 4) . '/docs/prompts/system-letter.md';
        self::assertFileExists($file);

        // Act: читаем файл и извлекаем тело промпта (от "Ты пишешь" до "без пояснений.")
        $body = $this->extractPromptBody((string) file_get_contents($file));

        // Assert: тело файла совпадает с константой
        self::assertSame(LetterPrompt::DEFAULT, $body);
    }

    /**
     * Проверяет, что запрещённые фразы присутствуют в промпте.
     * Это контроль целостности: если кто-то случайно удалит важную инструкцию, тест упадёт.
     *
     * @return void
     */
    public function testForbiddenPhrasesPresent(): void
    {
        // Assert: проверяем наличие ключевых инструкций
        self::assertStringContainsString('жду вашего ответа', LetterPrompt::DEFAULT);
        self::assertStringContainsString('Верни ТОЛЬКО текст письма', LetterPrompt::DEFAULT);
    }

    /**
     * Извлекает тело промпта из markdown-файла.
     * Тело начинается с "Ты пишешь" и заканчивается "без пояснений." (включительно).
     *
     * @param string $md Содержимое markdown-файла
     * @return string Извлечённое тело промпта
     */
    private function extractPromptBody(string $md): string
    {
        $start = strpos($md, 'Ты пишешь');
        self::assertNotFalse($start, 'в файле не найден текст промпта');
        $end = strpos($md, 'без пояснений.', $start);
        self::assertNotFalse($end);
        $end += strlen('без пояснений.');

        return rtrim(substr($md, $start, $end - $start));
    }
}
