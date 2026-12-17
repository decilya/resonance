<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Letter\Application\ActiveResume;
use App\Module\Letter\Application\ActiveResumeProviderInterface;
use App\Module\Letter\Application\NoActiveResumeException;

/**
 * Поставщик активного резюме для тестов: одно заданное резюме либо «резюме нет».
 */
final class InMemoryActiveResumeProvider implements ActiveResumeProviderInterface
{
    /**
     * @param ActiveResume|null $resume Резюме, которое вернётся; null — у владельца нет активного резюме
     */
    public function __construct(private readonly ?ActiveResume $resume)
    {
    }

    /**
     * Отдаёт заданное резюме.
     *
     * @param string $userId UUID владельца
     * @return ActiveResume Активное резюме
     * @throws NoActiveResumeException Если резюме не задано
     */
    #[\Override]
    public function activeResumeFor(string $userId): ActiveResume
    {
        return $this->resume ?? throw new NoActiveResumeException($userId);
    }
}
