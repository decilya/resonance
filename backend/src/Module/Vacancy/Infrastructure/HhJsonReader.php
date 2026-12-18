<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Infrastructure;

use App\Module\Vacancy\Application\HhApiUnavailableException;

/**
 * Чтение полей из разобранного JSON-ответа hh.ru с проверкой типов на границе: неожиданная форма даёт понятное
 * исключение здесь, а не тихое приведение типов дальше по коду.
 */
final readonly class HhJsonReader
{
    /**
     * Читает обязательную строку из ответа hh.ru.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return string Значение
     * @throws HhApiUnavailableException Если поля нет или оно не строка
     */
    public function stringAt(array $source, string $field): string
    {
        $value = $source[$field] ?? null;
        if (is_int($value)) {
            return (string) $value;
        }
        if (!is_string($value)) {
            throw new HhApiUnavailableException(sprintf('В ответе hh.ru нет строкового поля %s', $field));
        }

        return $value;
    }

    /**
     * Читает необязательную строку из ответа hh.ru.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return string|null Значение или null, если поля нет
     */
    public function nullableStringAt(array $source, string $field): ?string
    {
        $value = $source[$field] ?? null;

        return is_string($value) || is_int($value) ? (string) $value : null;
    }

    /**
     * Читает обязательное целое из ответа hh.ru.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return int Значение
     * @throws HhApiUnavailableException Если поля нет или оно не целое
     */
    public function intAt(array $source, string $field): int
    {
        $value = $source[$field] ?? null;
        if (!is_int($value)) {
            throw new HhApiUnavailableException(sprintf('В ответе hh.ru нет целого поля %s', $field));
        }

        return $value;
    }

    /**
     * Читает необязательное целое из ответа hh.ru.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return int|null Значение или null, если поля нет
     */
    public function nullableIntAt(array $source, string $field): ?int
    {
        $value = $source[$field] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * Читает вложенный объект; отсутствующий (null) превращает в пустой.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return array<array-key, mixed> Вложенный объект либо пустой массив
     */
    public function mapAt(array $source, string $field): array
    {
        $value = $source[$field] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * Читает массив вложенных объектов.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return list<array<array-key, mixed>> Элементы-объекты; не-объекты отбрасываются
     */
    public function listAt(array $source, string $field): array
    {
        $value = $source[$field] ?? null;
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, 'is_array'));
    }
}
