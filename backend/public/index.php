<?php

declare(strict_types=1);

use App\Kernel;

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

/**
 * Веб-точка входа: возвращает ядро Symfony для обработки запроса.
 *
 * @param array<string, mixed> $context контекст окружения от Runtime
 */
return function (array $context): Kernel {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
