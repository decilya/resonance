<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain\Rules;

/**
 * Сравнение значения со списком владельца без учёта регистра и пробелов по краям.
 */
final class ListMembership
{
    /**
     * Проверяет, есть ли значение в списке.
     *
     * @param list<string> $list Список владельца
     * @param string $value Проверяемое значение
     * @return bool true, если значение есть в списке
     */
    public static function contains(array $list, string $value): bool
    {
        $normalizedValue = self::normalize($value);
        foreach ($list as $listEntry) {
            if (self::normalize($listEntry) === $normalizedValue) {
                return true;
            }
        }

        return false;
    }

    /**
     * Приводит строку к единому виду для сравнения.
     *
     * @param string $text Исходная строка
     * @return string Строка в нижнем регистре без пробелов по краям
     */
    private static function normalize(string $text): string
    {
        return mb_strtolower(trim($text));
    }
}
