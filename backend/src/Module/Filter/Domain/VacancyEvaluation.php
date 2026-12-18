<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain;

use InvalidArgumentException;

/**
 * Итог отбора одной вакансии для одного пользователя: результат простых правил и оценки моделью.
 *
 * Причина отсева простым правилом хранится в виде «имя_правила: причина», чтобы
 * сводка могла посчитать отсев по каждому правилу (TZ 8.5.7).
 */
final readonly class VacancyEvaluation
{
    /**
     * @param string $id UUID оценки
     * @param string $vacancyId UUID вакансии
     * @param string $userId UUID пользователя
     * @param bool $hardFilterPassed Прошла ли вакансия простые правила
     * @param string|null $hardFilterReason «имя_правила: причина» при отсеве; null, если прошла
     * @param bool|null $aiMatch Решение модели; null, если модель не вызывалась
     * @param int|null $aiScore Оценка модели 0–100; null, если модель не вызывалась
     * @param string|null $aiReason Причина от модели; null, если модель не вызывалась
     * @throws InvalidArgumentException Если оценка модели вне диапазона 0–100
     */
    public function __construct(
        public string $id,
        public string $vacancyId,
        public string $userId,
        public bool $hardFilterPassed,
        public ?string $hardFilterReason,
        public ?bool $aiMatch,
        public ?int $aiScore,
        public ?string $aiReason,
    ) {
        if ($aiScore !== null && ($aiScore < 0 || $aiScore > 100)) {
            throw new InvalidArgumentException('Оценка модели должна быть от 0 до 100');
        }
    }
}
