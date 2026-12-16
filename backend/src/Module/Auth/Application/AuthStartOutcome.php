<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

/**
 * Итог запроса кода: исход и промежуточное состояние входа для следующего шага.
 */
final class AuthStartOutcome
{
    /**
     * @param AuthStartStatus $status Исход
     * @param string $loginState Непрозрачное состояние незавершённого входа; пусто, если код не запрошен
     */
    public function __construct(
        public readonly AuthStartStatus $status,
        public readonly string $loginState,
    ) {
    }
}
