<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Запрос на отправку отклика: вспомогательный браузерный процесс не хранит состояние,
 * поэтому данные входа передаются в каждом запросе (TZ 13).
 */
final class HhReplyRequest
{
    /**
     * @param string $storageState Расшифрованное состояние браузера (cookies) в виде JSON
     * @param string $vacancyUrl Адрес вакансии на hh.ru
     * @param string $letterText Итоговый текст письма
     * @param string|null $hhResumeId Номер резюме на hh.ru; null — по умолчанию
     */
    public function __construct(
        public readonly string $storageState,
        public readonly string $vacancyUrl,
        public readonly string $letterText,
        public readonly ?string $hhResumeId,
    ) {
    }
}
