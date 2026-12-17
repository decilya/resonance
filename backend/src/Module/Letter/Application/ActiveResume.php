<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Резюме, с которым владелец откликается: номер для связи с откликом и текст для модели.
 */
final class ActiveResume
{
    /**
     * @param string $resumeId UUID резюме
     * @param string $text Текст резюме для задания модели
     */
    public function __construct(
        public readonly string $resumeId,
        public readonly string $text,
    ) {
    }
}
