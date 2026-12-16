<?php

declare(strict_types=1);

namespace Tests\Integration\Shared\UI;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Сквозные проверки HTTP-слоя через настоящее ядро: маршруты подключены, защита и форма ошибок работают.
 */
final class ApiHttpTest extends WebTestCase
{
    /**
     * Проверка живости открыта без токена.
     *
     * @return void
     */
    public function testHealthIsOpen(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/v1/health');

        self::assertResponseStatusCodeSame(200);
    }

    /**
     * Защищённый метод без токена — 401 в единой форме.
     *
     * @return void
     */
    public function testProtectedRouteRequiresToken(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/v1/hh/status');

        self::assertResponseStatusCodeSame(401);
        self::assertStringContainsString('"unauthorized"', (string) $client->getResponse()->getContent());
    }

    /**
     * Пустое тело запроса подтверждения кода — 422 с перечнем нарушений, до обработчика дело не доходит.
     *
     * @return void
     */
    public function testInvalidPayloadGives422(): void
    {
        $client = static::createClient();

        $client->request('POST', '/api/v1/hh/connect/verify', server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->token(),
            'CONTENT_TYPE' => 'application/json',
        ], content: '{}');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('"validation_failed"', (string) $client->getResponse()->getContent());
    }

    /**
     * Неизвестный путь — 404 в единой форме.
     *
     * @return void
     */
    public function testUnknownRouteIsNotFoundInErrorFormat(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/v1/no-such-method', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token()]);

        self::assertResponseStatusCodeSame(404);
        self::assertStringContainsString('"error"', (string) $client->getResponse()->getContent());
    }

    /**
     * Токен доступа из окружения.
     *
     * @return string Токен
     */
    private function token(): string
    {
        $token = $_SERVER['API_BEARER_TOKEN'] ?? null;
        self::assertIsString($token);

        return $token;
    }
}
