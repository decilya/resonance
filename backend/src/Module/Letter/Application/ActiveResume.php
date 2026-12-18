<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Резюме, с которым владелец откликается: номер для связи с откликом и текст для модели.
 */
final readonly class ActiveResume
{
    /**
     * @param string $resumeId UUID резюме
     * @param string $text Текст резюме для задания модели
     */
    public function __construct(
        public string $resumeId,
        public string $text,
    ) {
    }
}
