<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy\Domain;

use App\Module\Vacancy\Domain\SalaryRange;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Тесты диапазона зарплаты: сравнение с порогом и защита от некорректных значений.
 */
final class SalaryRangeTest extends TestCase
{
    /**
     * Случаи сравнения с минимальной зарплатой: [от, до, порог, ожидаемый результат].
     *
     * @return iterable<string, array{?int, ?int, ?int, bool}>
     */
    public static function minimumCases(): iterable
    {
        yield 'порог не задан' => [100000, 200000, null, true];
        yield 'нижняя граница выше порога' => [120000, 200000, 90000, true];
        yield 'нижняя граница ниже порога' => [80000, 150000, 90000, false];
        yield 'указана только верхняя, выше порога' => [null, 150000, 90000, true];
        yield 'указана только верхняя, ниже порога' => [null, 50000, 90000, false];
        yield 'зарплата не указана, порог задан' => [null, null, 90000, false];
        yield 'зарплата не указана, порога нет' => [null, null, null, true];
    }

    /**
     * Сравнение с порогом: при отсутствии нижней границы берётся верхняя.
     *
     * @param int|null $from Нижняя граница
     * @param int|null $to Верхняя граница
     * @param int|null $minimum Порог владельца
     * @param bool $expected Ожидаемый результат
     * @return void
     */
    #[DataProvider('minimumCases')]
    public function testMeetsMinimum(?int $from, ?int $to, ?int $minimum, bool $expected): void
    {
        $salary = new SalaryRange($from, $to, $from === null && $to === null ? null : 'RUB');

        self::assertSame($expected, $salary->meetsMinimum($minimum));
    }

    /**
     * Нижняя граница выше верхней — ошибка данных.
     *
     * @return void
     */
    public function testInvertedRangeRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SalaryRange(200000, 100000, 'RUB');
    }

    /**
     * Сумма без валюты не имеет смысла.
     *
     * @return void
     */
    public function testAmountWithoutCurrencyRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SalaryRange(100000, null, null);
    }

    /**
     * Неуказанная зарплата распознаётся и не превращается в ноль.
     *
     * @return void
     */
    public function testUnspecifiedSalaryStaysNull(): void
    {
        $salary = new SalaryRange(null, null, null);

        self::assertTrue($salary->isUnspecified());
        self::assertNull($salary->from);
        self::assertNull($salary->to);
    }
}
