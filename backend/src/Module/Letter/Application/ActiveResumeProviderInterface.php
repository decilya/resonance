<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Поставщик активного резюме владельца: резюме хранятся отдельно от писем, модулю писем нужно только действующее.
 */
interface ActiveResumeProviderInterface
{
    /**
     * Возвращает действующее резюме владельца: самое свежее из активных.
     *
     * @param string $userId UUID владельца
     * @return ActiveResume Резюме с текстом для модели
     * @throws NoActiveResumeException Если активного резюме нет
     */
    public function activeResumeFor(string $userId): ActiveResume;
}
