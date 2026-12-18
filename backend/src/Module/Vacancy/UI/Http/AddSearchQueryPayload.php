<?php

declare(strict_types=1);

namespace App\Module\Vacancy\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса «добавить поисковую фразу».
 */
final class AddSearchQueryPayload
{
    /**
     * @param string $queryText Текст фразы для поиска на hh.ru
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public readonly string $queryText,
    ) {
    }
}
