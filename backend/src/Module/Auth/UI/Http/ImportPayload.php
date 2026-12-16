<?php

declare(strict_types=1);

namespace App\Module\Auth\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса POST /hh/connect/import: данные браузера, вставленные владельцем.
 */
final class ImportPayload
{
    /** Наибольший размер вставленных данных, знаков: cookies браузера занимают единицы килобайт. */
    private const MAX_LENGTH = 200000;

    /**
     * @param string $storageStateJson JSON состояния браузера
     * @param bool $acceptRisk Согласие с риском блокировки (обязательно при первом подключении)
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: self::MAX_LENGTH)]
        #[\SensitiveParameter]
        public readonly string $storageStateJson,
        public readonly bool $acceptRisk = false,
    ) {
    }
}
