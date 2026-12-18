<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use App\Module\Letter\Domain\LetterSettings;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Задание на написание письма к вакансии (из события vacancy.filtered).
 */
final readonly class GenerateLetterCommand
{
    /**
     * @param string $userId UUID владельца
     * @param string $resumeId UUID резюме, с которым откликаемся
     * @param string $resumeText Текст резюме для модели
     * @param Vacancy $vacancy Вакансия
     * @param LetterSettings $settings Настройки генерации владельца
     */
    public function __construct(
        public string $userId,
        public string $resumeId,
        public string $resumeText,
        public Vacancy $vacancy,
        public LetterSettings $settings,
    ) {
    }
}
