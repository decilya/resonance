<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy\Domain;

use App\Module\Vacancy\Domain\CodeWordExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Тесты извлечения кодового слова (анти-спам проверки работодателя) из описания вакансии.
 */
final class CodeWordExtractorTest extends TestCase
{
    /**
     * Описания, в которых кодовое слово есть: [текст, ожидаемое слово].
     *
     * @return iterable<string, array{string, string}>
     */
    public static function descriptionsWithCodeWord(): iterable
    {
        yield 'напишите слово' => ['Мы ищем разработчика. Напишите слово Радуга в отклике.', 'Радуга'];
        yield 'напишите слово в кавычках' => ['Для отклика напишите слово «Синий кит» в письме.', 'Синий кит'];
        yield 'в отклике укажите' => ['В отклике укажите слово ландыш, чтобы мы заметили вас.', 'ландыш'];
        yield 'в письме укажите фразу в кавычках' => ['В сопроводительном письме укажите фразу "я читал описание".', 'я читал описание'];
        yield 'кодовое слово с двоеточием' => ['Условия: удалёнка. Кодовое слово: Маяк-7', 'Маяк-7'];
        yield 'укажите в письме кодовое слово' => ['Пожалуйста, укажите в письме кодовое слово Орбита!', 'Орбита'];
        yield 'регистр глаголов не важен' => ['НАПИШИТЕ СЛОВО Ёлка', 'Ёлка'];
    }

    /**
     * Описания без кодового слова: извлечь нечего.
     *
     * @return iterable<string, array{string}>
     */
    public static function descriptionsWithoutCodeWord(): iterable
    {
        yield 'обычное описание' => ['Ищем PHP-разработчика, опыт от 3 лет, Symfony, PostgreSQL.'];
        yield 'глагол без слова' => ['Напишите нам о своём опыте работы с Kafka.'];
        yield 'пустое описание' => [''];
    }

    /**
     * Кодовое слово находится по разным формулировкам и сохраняет регистр и дефисы.
     *
     * @param string $description Описание вакансии
     * @param string $expectedWord Ожидаемое слово или фраза
     * @return void
     */
    #[DataProvider('descriptionsWithCodeWord')]
    public function testExtractsCodeWord(string $description, string $expectedWord): void
    {
        self::assertSame($expectedWord, (new CodeWordExtractor())->extract($description));
    }

    /**
     * Если требования кодового слова нет, возвращается null, а не пустая строка.
     *
     * @param string $description Описание вакансии
     * @return void
     */
    #[DataProvider('descriptionsWithoutCodeWord')]
    public function testReturnsNullWhenNoCodeWord(string $description): void
    {
        self::assertNull((new CodeWordExtractor())->extract($description));
    }
}
