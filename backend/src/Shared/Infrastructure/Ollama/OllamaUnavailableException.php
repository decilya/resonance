<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Ollama;

use RuntimeException;

/**
 * Ollama не дала разбираемого ответа: сеть, код ошибки, не JSON или ответ без текста модели. Неудача временная;
 * каждый клиент (письма, отбор, сообщения) переводит её в исключение своего модуля.
 */
final class OllamaUnavailableException extends RuntimeException
{
}
