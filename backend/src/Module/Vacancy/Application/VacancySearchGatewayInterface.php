<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use App\Module\Vacancy\Domain\Vacancy;

/**
 * Источник вакансий (hh.ru). За интерфейсом можно держать цепочку запасных путей:
 * открытый API, затем авторизованная сессия, затем браузер (TZ 4.3, 13).
 */
interface VacancySearchGatewayInterface
{
    /**
     * Ищет вакансии по тексту запроса и возвращает одну страницу выдачи.
     *
     * @param string $queryText Текст поисковой фразы
     * @param int $pageNumber Номер страницы, начиная с 0
     * @return VacancySearchPage Номера вакансий страницы и число страниц
     * @throws HhRateLimitedException Если hh.ru или наш ограничитель просит подождать
     * @throws HhAccessDeniedException Если hh.ru отказал в доступе
     * @throws HhApiUnavailableException Если hh.ru временно недоступен
     */
    public function searchPage(string $queryText, int $pageNumber): VacancySearchPage;

    /**
     * Загружает полное описание вакансии отдельным обращением.
     *
     * @param string $hhVacancyId Номер вакансии на hh.ru
     * @return Vacancy Вакансия с полным описанием (кодовое слово ещё не извлечено)
     * @throws HhRateLimitedException Если hh.ru или наш ограничитель просит подождать
     * @throws HhAccessDeniedException Если hh.ru отказал в доступе
     * @throws HhApiUnavailableException Если hh.ru временно недоступен
     */
    public function fetchDetails(string $hhVacancyId): Vacancy;
}
