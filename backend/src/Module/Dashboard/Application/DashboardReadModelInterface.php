<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

use DateTimeImmutable;

/**
 * Запросы сводки к таблицам откликов, оценок и сообщений (TZ 8.9.5): не к журналу действий.
 * Периоды задаются полуинтервалом [от, до).
 */
interface DashboardReadModelInterface
{
    /**
     * Сколько откликов отправлено за период.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return int Число отправленных откликов
     */
    public function countSent(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int;

    /**
     * Сколько откликов получили приглашение за период.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return int Число откликов с приглашением
     */
    public function countInvitations(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int;

    /**
     * Сколько вакансий отсеяно простыми правилами за период.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return int Число вакансий
     */
    public function countRejectedByRules(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int;

    /**
     * Сколько вакансий отсеяно языковой моделью за период.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return int Число вакансий
     */
    public function countRejectedByModel(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int;

    /**
     * Сколько откликов отправлено начиная с момента (для остатка до суточного предела).
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $since Начало окна
     * @return int Число откликов
     */
    public function countSentSince(string $userId, DateTimeImmutable $since): int;

    /**
     * Сколько откликов отправлено за всё время.
     *
     * @param string $userId UUID владельца
     * @return int Число откликов
     */
    public function countTotalSent(string $userId): int;

    /**
     * Сколько откликов получили приглашение за всё время.
     *
     * @param string $userId UUID владельца
     * @return int Число откликов
     */
    public function countTotalInvitations(string $userId): int;

    /**
     * Отправки по дням; дни без отправок в результат не входят.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return list<DailyCount> Числа по дням
     */
    public function sentPerDay(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Приглашения по дням; дни без приглашений в результат не входят.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return list<DailyCount> Числа по дням
     */
    public function invitationsPerDay(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Причины отсева с количеством.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $from Начало периода
     * @param DateTimeImmutable $to Конец периода (не включая)
     * @return list<ReasonCount> Причины (правило или ai_filter) с количеством
     */
    public function rejectionReasonCounts(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array;
}
