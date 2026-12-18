<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Резюме, как его отдал hh.ru через браузерный процесс.
 */
final readonly class HhResume
{
    /**
     * @param string $hhResumeId Номер резюме на hh.ru
     * @param string $title Название
     * @param string $text Текст резюме; пустой, если страница списка его не показывает
     */
    public function __construct(
        public string $hhResumeId,
        public string $title,
        public string $text,
    ) {
    }
}
