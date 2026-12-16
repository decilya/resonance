<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Локальная модель недоступна, а платные источники закрыты месячным ограничителем расходов.
 * Генерацию нужно поставить на паузу и уведомить владельца (TZ 12).
 */
final class LlmSpendLimitReachedException extends LlmUnavailableException
{
}
