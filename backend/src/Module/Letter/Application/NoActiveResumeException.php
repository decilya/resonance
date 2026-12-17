<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use RuntimeException;

/**
 * У владельца нет активного резюме: письмо писать не с чем. Неудача постоянная, пока резюме не добавлено.
 */
final class NoActiveResumeException extends RuntimeException
{
    /**
     * @param string $userId UUID владельца без активного резюме
     */
    public function __construct(string $userId)
    {
        parent::__construct(sprintf('У владельца %s нет активного резюме', $userId));
    }
}
