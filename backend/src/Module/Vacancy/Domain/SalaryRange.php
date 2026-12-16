<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Domain;

use InvalidArgumentException;

/**
 * Диапазон зарплаты вакансии.
 *
 * Неизменяемый объект-значение. Отсутствие зарплаты — это null в обеих границах,
 * а не ноль. Если указана только одна граница, она считается предлагаемой суммой
 * при сравнении с порогом владельца.
 */
final class SalaryRange
{
    /**
     * @param int|null $from Нижняя граница (в единицах валюты) или null
     * @param int|null $to Верхняя граница или null
     * @param string|null $currency Код валюты (RUB, USD ...); null, если зарплата не указана
     * @throws InvalidArgumentException Если нижняя граница выше верхней или сумма указана без валюты
     */
    public function __construct(
        public readonly ?int $from,
        public readonly ?int $to,
        public readonly ?string $currency,
    ) {
        if ($from !== null && $to !== null && $from > $to) {
            throw new InvalidArgumentException('Нижняя граница зарплаты больше верхней');
        }
        if (($from !== null || $to !== null) && $currency === null) {
            throw new InvalidArgumentException('Для указанной зарплаты нужна валюта');
        }
    }

    /**
     * Проверяет, что зарплата не ниже порога владельца.
     *
     * @param int|null $minimum Минимально приемлемая зарплата; null — порог не задан
     * @return bool true, если вакансия проходит по зарплате
     */
    public function meetsMinimum(?int $minimum): bool
    {
        if ($minimum === null) {
            return true;
        }
        $effectiveSalary = $this->effectiveAmount();

        return $effectiveSalary !== null && $effectiveSalary >= $minimum;
    }

    /**
     * Сумма для сравнения с порогом: нижняя граница, а если указана только верхняя — она (TZ 6.1).
     *
     * @return int|null Сумма; null, если зарплата не указана
     */
    public function effectiveAmount(): ?int
    {
        return $this->from ?? $this->to;
    }

    /**
     * Проверяет, что работодатель не указал зарплату.
     *
     * @return bool true, если обе границы отсутствуют
     */
    public function isUnspecified(): bool
    {
        return $this->from === null && $this->to === null;
    }
}
