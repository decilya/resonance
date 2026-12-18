<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Ответ браузерного процесса на запрос списка резюме.
 */
final class HhResumesFetchResult
{
    /**
     * @param HhResumesFetchStatus $status Исход
     * @param list<HhResume> $resumes Резюме; пусто, если исход не Ok
     */
    public function __construct(
        public readonly HhResumesFetchStatus $status,
        public readonly array $resumes = [],
    ) {
    }
}
