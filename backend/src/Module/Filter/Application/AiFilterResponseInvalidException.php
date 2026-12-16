<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use RuntimeException;

/**
 * Модель дважды ответила не в заданной форме. Сообщение уходит в очередь необработанных.
 */
final class AiFilterResponseInvalidException extends RuntimeException
{
}
