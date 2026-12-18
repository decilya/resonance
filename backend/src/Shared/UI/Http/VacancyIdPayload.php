<?php

declare(strict_types=1);

namespace App\Shared\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело пробных запросов к модели: вакансия, на которой модель проверяется.
 */
final readonly class VacancyIdPayload
{
    /**
     * @param string $vacancyId UUID вакансии
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $vacancyId,
    ) {
    }
}
