<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

/**
 * Источник переписки по откликам (hh.ru через вспомогательный браузерный процесс).
 */
interface NegotiationsGatewayInterface
{
    /**
     * Загружает сообщения переписки по отклику. Сбои возвращаются статусом, а не исключением.
     *
     * @param string $storageState Расшифрованное состояние браузера владельца
     * @param string $hhVacancyId Номер вакансии на hh.ru: по нему находится чат отклика
     * @return NegotiationFetchResult Статус и сообщения
     */
    public function fetchMessages(string $storageState, string $hhVacancyId): NegotiationFetchResult;
}
