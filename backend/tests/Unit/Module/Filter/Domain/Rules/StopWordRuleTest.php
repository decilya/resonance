<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\Rules\StopWordRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FilterSettingsFactory;
use Tests\Support\VacancyFactory;

/**
 * Тесты правила стоп-слов (TZ 8.4.5): без учёта регистра, только целые слова,
 * в названии и описании.
 */
final class StopWordRuleTest extends TestCase
{
    /**
     * Случаи: [название, описание, стоп-слова, отсев].
     *
     * @return iterable<string, array{string, string, list<string>, bool}>
     */
    public static function stopWordCases(): iterable
    {
        yield 'нет стоп-слов' => ['PHP', 'Ищем разработчика', [], false];
        yield 'слово в описании' => ['PHP', 'Работа в стартапе без выходных', ['стартапе'], true];
        yield 'слово в названии' => ['Стажёр PHP', 'Описание', ['стажёр'], true];
        yield 'регистр не важен' => ['PHP', 'Требуется ОПЫТ с 1С', ['1с'], true];
        yield 'часть слова не считается' => ['PHP', 'Работа с продажами', ['продажа'], false];
        yield 'фраза из нескольких слов' => ['PHP', 'Это холодные звонки по базе', ['холодные звонки'], true];
        yield 'знаки препинания вокруг слова' => ['PHP', 'Опыт: Java, Kotlin.', ['kotlin'], true];
        yield 'слово не встречается' => ['PHP', 'Symfony и PostgreSQL', ['wordpress'], false];
    }

    /**
     * Стоп-слово находится по целым словам.
     *
     * @param string $title Название вакансии
     * @param string $description Описание вакансии
     * @param list<string> $stopWords Стоп-слова владельца
     * @param bool $shouldReject Ожидается ли отсев
     * @return void
     */
    #[DataProvider('stopWordCases')]
    public function testFindsWholeWords(string $title, string $description, array $stopWords, bool $shouldReject): void
    {
        $verdict = (new StopWordRule())->evaluate(
            VacancyFactory::create(description: $description, title: $title),
            FilterSettingsFactory::create(stopWords: $stopWords),
        );

        self::assertSame($shouldReject, $verdict->isRejected());
    }

    /**
     * В причине отсева названо сработавшее стоп-слово — владелец видит, почему отсеяна вакансия.
     *
     * @return void
     */
    public function testReasonNamesTheStopWord(): void
    {
        $verdict = (new StopWordRule())->evaluate(
            VacancyFactory::create(description: 'Нужен опыт в стартапе'),
            FilterSettingsFactory::create(stopWords: ['стартапе']),
        );

        self::assertStringContainsString('стартапе', $verdict->reason);
        self::assertSame('stop_word', (new StopWordRule())->name());
    }

    /**
     * Спецсимволы регулярных выражений в стоп-словах не ломают проверку.
     *
     * @return void
     */
    public function testRegexSpecialCharactersAreEscaped(): void
    {
        $verdict = (new StopWordRule())->evaluate(
            VacancyFactory::create(description: 'Знание C++ обязательно'),
            FilterSettingsFactory::create(stopWords: ['c++', '(']),
        );

        self::assertTrue($verdict->isRejected());
    }
}
