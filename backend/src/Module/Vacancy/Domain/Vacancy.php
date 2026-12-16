<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Domain;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Вакансия hh.ru, сохранённая для отбора и отклика.
 *
 * Неизменяемая. Необязательные поля (компания, город, формат, занятость, кодовое слово)
 * равны null, когда hh.ru их не указал: пустая строка вместо null не допускается.
 */
final class Vacancy
{
    /**
     * @param string $id Внутренний идентификатор (UUID)
     * @param string $hhVacancyId Номер вакансии на hh.ru; по нему вакансия уникальна
     * @param string $title Название вакансии
     * @param string $description Полное описание в виде простого текста
     * @param string|null $companyName Название работодателя
     * @param string|null $companyHhId Номер работодателя на hh.ru
     * @param SalaryRange $salary Зарплата (может быть не указана)
     * @param string|null $city Город
     * @param string|null $workFormat Формат работы: remote, office или hybrid
     * @param string|null $employment Занятость: full, part или иная (как у hh.ru)
     * @param string $url Ссылка на вакансию на hh.ru
     * @param string|null $codeWord Кодовое слово из описания (анти-спам проверка работодателя)
     * @param DateTimeImmutable $publishedAt Когда вакансия опубликована
     * @throws InvalidArgumentException Если обязательное поле пустое
     */
    public function __construct(
        public readonly string $id,
        public readonly string $hhVacancyId,
        public readonly string $title,
        public readonly string $description,
        public readonly ?string $companyName,
        public readonly ?string $companyHhId,
        public readonly SalaryRange $salary,
        public readonly ?string $city,
        public readonly ?string $workFormat,
        public readonly ?string $employment,
        public readonly string $url,
        public readonly ?string $codeWord,
        public readonly DateTimeImmutable $publishedAt,
    ) {
        if ($hhVacancyId === '' || $title === '' || $url === '') {
            throw new InvalidArgumentException('Номер, название и ссылка вакансии обязательны');
        }
    }

    /**
     * Возвращает копию вакансии с другим кодовым словом (найденным или исправленным владельцем).
     *
     * @param string|null $newCodeWord Кодовое слово; null — убрать
     * @return self Новая вакансия, остальные поля прежние
     */
    public function withCodeWord(?string $newCodeWord): self
    {
        return new self(
            $this->id,
            $this->hhVacancyId,
            $this->title,
            $this->description,
            $this->companyName,
            $this->companyHhId,
            $this->salary,
            $this->city,
            $this->workFormat,
            $this->employment,
            $this->url,
            $newCodeWord,
            $this->publishedAt,
        );
    }
}
