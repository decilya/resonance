<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence;

use UnexpectedValueException;

/**
 * Строка результата SQL-запроса с проверкой типов при чтении.
 *
 * DBAL отдаёт значения как mixed. Репозитории читают поля через этот класс,
 * поэтому неожиданный тип (например, NULL вместо строки) даёт понятное исключение
 * на границе с базой, а не тихое приведение типов дальше по коду.
 */
final class TypedRow
{
    /**
     * @param array<string, mixed> $columns Столбцы строки: имя => значение
     */
    public function __construct(private readonly array $columns)
    {
    }

    /**
     * Читает обязательное строковое поле.
     *
     * @param string $column Имя столбца
     * @return string Значение
     * @throws UnexpectedValueException Если значение не строка
     */
    public function string(string $column): string
    {
        $value = $this->columns[$column] ?? null;
        if (!is_string($value)) {
            throw new UnexpectedValueException(sprintf('Столбец %s ожидался строкой', $column));
        }

        return $value;
    }

    /**
     * Читает строковое поле, которое может быть NULL.
     *
     * @param string $column Имя столбца
     * @return string|null Значение или null, если в базе NULL
     * @throws UnexpectedValueException Если значение не строка и не NULL
     */
    public function nullableString(string $column): ?string
    {
        $value = $this->columns[$column] ?? null;
        if ($value === null) {
            return null;
        }

        return $this->string($column);
    }

    /**
     * Читает обязательное целое поле (в том числе COUNT и SMALLINT).
     *
     * @param string $column Имя столбца
     * @return int Значение
     * @throws UnexpectedValueException Если значение не целое
     */
    public function int(string $column): int
    {
        $value = $this->columns[$column] ?? null;
        if (is_string($value) && ctype_digit(ltrim($value, '-'))) {
            return (int) $value;
        }
        if (!is_int($value)) {
            throw new UnexpectedValueException(sprintf('Столбец %s ожидался целым числом', $column));
        }

        return $value;
    }

    /**
     * Читает целое поле, которое может быть NULL (например, зарплата).
     *
     * @param string $column Имя столбца
     * @return int|null Значение или null, если в базе NULL
     * @throws UnexpectedValueException Если значение не целое и не NULL
     */
    public function nullableInt(string $column): ?int
    {
        if (($this->columns[$column] ?? null) === null) {
            return null;
        }

        return $this->int($column);
    }

    /**
     * Читает булево поле.
     *
     * @param string $column Имя столбца
     * @return bool Значение
     * @throws UnexpectedValueException Если значение не булево
     */
    public function bool(string $column): bool
    {
        $value = $this->columns[$column] ?? null;
        if (!is_bool($value)) {
            throw new UnexpectedValueException(sprintf('Столбец %s ожидался булевым', $column));
        }

        return $value;
    }

    /**
     * Читает булево поле, которое может быть NULL (например, решение модели, когда она не вызывалась).
     *
     * @param string $column Имя столбца
     * @return bool|null Значение или null, если в базе NULL
     * @throws UnexpectedValueException Если значение не булево и не NULL
     */
    public function nullableBool(string $column): ?bool
    {
        if (($this->columns[$column] ?? null) === null) {
            return null;
        }

        return $this->bool($column);
    }

    /**
     * Читает JSON-столбец (JSONB) со списком строк, например города или стоп-слова.
     *
     * @param string $column Имя столбца
     * @return list<string> Строки списка; нестроковые элементы отбрасываются
     * @throws UnexpectedValueException Если значение не JSON-массив
     */
    public function stringList(string $column): array
    {
        try {
            $jsonList = json_decode($this->string($column), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UnexpectedValueException(sprintf('Столбец %s ожидался JSON-массивом', $column));
        }
        if (!is_array($jsonList)) {
            throw new UnexpectedValueException(sprintf('Столбец %s ожидался JSON-массивом', $column));
        }

        return array_values(array_filter($jsonList, is_string(...)));
    }

    /**
     * Читает двоичный столбец (BYTEA): драйвер PostgreSQL отдаёт его либо строкой, либо потоком.
     *
     * @param string $column Имя столбца
     * @return string Байты значения
     * @throws UnexpectedValueException Если значение не двоичное
     */
    public function binary(string $column): string
    {
        $value = $this->columns[$column] ?? null;
        if (is_resource($value)) {
            $value = stream_get_contents($value);
        }
        if (!is_string($value)) {
            throw new UnexpectedValueException(sprintf('Столбец %s ожидался двоичным значением', $column));
        }

        return $value;
    }
}
