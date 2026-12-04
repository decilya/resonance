<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Гарантируем валидный 32-байтный ключ для тестов, если в окружении его нет.
if (($_SERVER['HH_ENCRYPTION_KEY'] ?? '') === '') {
    $_SERVER['HH_ENCRYPTION_KEY'] = base64_encode(sodium_crypto_secretbox_keygen());
    $_ENV['HH_ENCRYPTION_KEY'] = $_SERVER['HH_ENCRYPTION_KEY'];
}
