<?php

declare(strict_types=1);

namespace App\Shared\UI\Http;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Единая форма ошибок API: {error: {code, message, details?}} (TZ 10).
 */
final class ApiErrorResponse
{
    /**
     * Строит ответ с ошибкой.
     *
     * @param int $statusCode HTTP-код
     * @param string $code Машинный код ошибки (snake_case), по нему интерфейс выбирает поведение
     * @param string $message Сообщение для человека
     * @param array<string, mixed> $details Подробности (например, список нарушений); пусто — поле не добавляется
     * @return JsonResponse Ответ с ошибкой
     */
    public static function create(int $statusCode, string $code, string $message, array $details = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }

        $response = new JsonResponse(['error' => $error], $statusCode);
        $response->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $response;
    }
}
