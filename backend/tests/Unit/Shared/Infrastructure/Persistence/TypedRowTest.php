<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Infrastructure\Persistence;

use App\Shared\Infrastructure\Persistence\TypedRow;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Тесты типизированного чтения строк результата SQL.
 */
final class TypedRowTest extends TestCase
{
    /**
     * Значения нужных типов читаются как есть; COUNT в виде строки превращается в целое.
     *
     * @return void
     */
    public function testReadsValuesOfExpectedTypes(): void
    {
        $row = new TypedRow(['title' => 'PHP', 'salary' => 100000, 'total' => '42', 'active' => true]);

        self::assertSame('PHP', $row->string('title'));
        self::assertSame(100000, $row->int('salary'));
        self::assertSame(42, $row->int('total'));
        self::assertTrue($row->bool('active'));
    }

    /**
     * NULL в допускающих его полях остаётся null и не подменяется нулём или пустой строкой.
     *
     * @return void
     */
    public function testNullableFieldsKeepNull(): void
    {
        $row = new TypedRow(['salary_from' => null, 'city' => null]);

        self::assertNull($row->nullableInt('salary_from'));
        self::assertNull($row->nullableString('city'));
        self::assertNull($row->nullableInt('missing'));
    }

    /**
     * NULL в обязательном поле — ошибка на границе с базой, а не пустая строка.
     *
     * @return void
     */
    public function testNullInRequiredStringRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);

        (new TypedRow(['title' => null]))->string('title');
    }

    /**
     * Нечисловая строка не превращается в целое.
     *
     * @return void
     */
    public function testNonNumericIntegerRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);

        (new TypedRow(['total' => 'abc']))->int('total');
    }

    /**
     * Небулево значение в булевом поле отвергается.
     *
     * @return void
     */
    public function testNonBooleanRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);

        (new TypedRow(['active' => 1]))->bool('active');
    }
}
