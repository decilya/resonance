<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

// Контейнер php задаёт APP_ENV=prod реальной переменной окружения, а тесты обязаны идти в окружении test
// (база rezonans_test, test.service_container) — переопределяем явно, до чтения .env.
putenv('APP_ENV=test');
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Гарантируем валидный 32-байтный ключ для тестов, если в окружении его нет.
if (($_SERVER['HH_ENCRYPTION_KEY'] ?? '') === '') {
    $_SERVER['HH_ENCRYPTION_KEY'] = base64_encode(sodium_crypto_secretbox_keygen());
    $_ENV['HH_ENCRYPTION_KEY'] = $_SERVER['HH_ENCRYPTION_KEY'];
}
