<?php

declare(strict_types=1);

namespace App\Module\Letter\Domain;

/**
 * Резюме владельца, с которым он откликается.
 */
final class Resume
{
    /**
     * @param string $id UUID резюме
     * @param string|null $hhResumeId Номер на hh.ru; null — резюме введено вручную
     * @param string $title Название
     * @param string $text Текст резюме для модели (пустой, пока не заполнен)
     * @param bool $isActive Участвует ли в откликах
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $hhResumeId,
        public readonly string $title,
        public readonly string $text,
        public readonly bool $isActive,
    ) {
    }
}
