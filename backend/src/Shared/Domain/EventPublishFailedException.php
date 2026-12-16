<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use RuntimeException;

/**
 * Брокер не подтвердил доставку сообщения (недоступен, таймаут, отказ).
 */
final class EventPublishFailedException extends RuntimeException
{
}
