<?php

declare(strict_types=1);

namespace App\Module\Auth\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса POST /hh/connect/verify: код из сообщения hh.ru.
 */
final readonly class ConnectVerifyPayload
{
    /**
     * @param string $code Код из сообщения hh.ru (4–8 цифр); нигде не сохраняется
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex(pattern: '/^\d{4,8}$/', message: 'Код состоит из 4–8 цифр')]
        #[\SensitiveParameter]
        public string $code,
    ) {
    }
}
