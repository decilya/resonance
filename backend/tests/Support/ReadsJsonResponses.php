<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Чтение JSON-ответов контроллеров в тестах: тело и код ошибки единой формы {error: {code, message}}.
 * Подключается в наследников TestCase.
 */
trait ReadsJsonResponses
{
    /**
     * Разбирает JSON-ответ.
     *
     * @param JsonResponse $response Ответ
     * @return array<string, mixed> Тело ответа
     */
    private function decode(JsonResponse $response): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }

    /**
     * Код ошибки из ответа единой формы.
     *
     * @param JsonResponse $response Ответ с ошибкой
     * @return string Код ошибки
     */
    private function errorCode(JsonResponse $response): string
    {
        $error = $this->decode($response)['error'] ?? null;
        self::assertIsArray($error);
        self::assertIsString($error['code'] ?? null);

        return $error['code'];
    }
}
