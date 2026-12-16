<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Domain;

/**
 * Хранилище вакансий. Реализация скрывает базу данных от домена и обработчиков.
 */
interface VacancyRepositoryInterface
{
    /**
     * Сохраняет вакансию, если вакансии с таким номером на hh.ru ещё нет.
     * Идемпотентность обеспечивает уникальный ключ в базе, а не предварительная проверка.
     *
     * @param Vacancy $vacancy Вакансия
     * @return bool true, если вакансия новая и сохранена; false, если уже была
     */
    public function insertIfNew(Vacancy $vacancy): bool;

    /**
     * Оставляет из списка номера, которых ещё нет в хранилище.
     * Нужен, чтобы не скачивать описания уже известных вакансий; сама защита от дублей — insertIfNew.
     *
     * @param list<string> $hhVacancyIds Номера вакансий на hh.ru
     * @return list<string> Номера, которых нет в хранилище, в исходном порядке
     */
    public function filterUnknownHhIds(array $hhVacancyIds): array;

    /**
     * Возвращает вакансию по внутреннему идентификатору.
     *
     * @param string $vacancyId UUID вакансии
     * @return Vacancy Найденная вакансия
     * @throws \OutOfBoundsException Если вакансии с таким идентификатором нет
     */
    public function getById(string $vacancyId): Vacancy;

    /**
     * Меняет кодовое слово вакансии (ручная правка владельца).
     *
     * @param string $vacancyId UUID вакансии
     * @param string|null $codeWord Новое слово; null — убрать
     * @return void
     * @throws \OutOfBoundsException Если вакансии с таким идентификатором нет
     */
    public function updateCodeWord(string $vacancyId, ?string $codeWord): void;
}
