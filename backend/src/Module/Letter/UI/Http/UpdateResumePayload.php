<?php

declare(strict_types=1);

namespace App\Module\Letter\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса «изменить резюме» (PUT /resumes/{id}): название, текст для модели и участие в откликах.
 */
final readonly class UpdateResumePayload
{
    /**
     * @param string $title Название резюме
     * @param string $text Текст резюме, который видит модель (hh.ru пока отдаёт только названия)
     * @param bool $isActive Участвует ли резюме в откликах
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $title,
        #[Assert\Length(max: 20000)]
        public string $text,
        public bool $isActive,
    ) {
    }
}
