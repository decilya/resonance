<?php

declare(strict_types=1);

namespace App\Module\Letter\Domain;

use App\Module\Letter\Application\HhResume;

/**
 * Хранилище резюме владельца.
 */
interface ResumeRepositoryInterface
{
    /**
     * Все резюме владельца, свежие первыми.
     *
     * @param string $userId UUID владельца
     * @return list<Resume> Резюме
     */
    public function findAll(string $userId): array;

    /**
     * Сохраняет резюме, полученные с hh.ru: новые добавляются, известные получают новое название.
     * Текст, который владелец уже вписал, не затирается пустым текстом (hh.ru его пока не отдаёт).
     *
     * @param string $userId UUID владельца
     * @param list<HhResume> $hhResumes Резюме с hh.ru
     * @return void
     */
    public function saveSynced(string $userId, array $hhResumes): void;

    /**
     * Правка резюме владельцем.
     *
     * @param string $userId UUID владельца
     * @param string $resumeId UUID резюме
     * @param string $title Название
     * @param string $text Текст для модели
     * @param bool $isActive Участвует ли в откликах
     * @return bool true, если резюме было и изменено; false, если такого у владельца нет
     */
    public function update(string $userId, string $resumeId, string $title, string $text, bool $isActive): bool;
}
