<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Letter\Application\HhResume;
use App\Module\Letter\Domain\Resume;
use App\Module\Letter\Domain\ResumeRepositoryInterface;

/**
 * Хранилище резюме в памяти для тестов; правила синхронизации — как в базе (пустой текст не затирает вписанный).
 */
final class InMemoryResumeRepository implements ResumeRepositoryInterface
{
    /** @var array<string, Resume> Резюме по номерам; все принадлежат владельцу «owner-1» */
    private array $resumesById = [];

    /**
     * Все резюме.
     *
     * @param string $userId Владелец
     * @return list<Resume> Резюме
     */
    #[\Override]
    public function findAll(string $userId): array
    {
        return array_values($this->resumesById);
    }

    /**
     * Сохраняет резюме с hh.ru по номеру на hh.ru.
     *
     * @param string $userId Владелец
     * @param list<HhResume> $hhResumes Резюме
     * @return void
     */
    #[\Override]
    public function saveSynced(string $userId, array $hhResumes): void
    {
        foreach ($hhResumes as $hhResume) {
            $known = $this->findByHhId($hhResume->hhResumeId);
            $id = $known === null ? 'resume-' . (count($this->resumesById) + 1) : $known->id;
            $text = $hhResume->text === '' && $known !== null ? $known->text : $hhResume->text;
            $this->resumesById[$id] = new Resume($id, $hhResume->hhResumeId, $hhResume->title, $text, $known === null || $known->isActive);
        }
    }

    /**
     * Ищет резюме по номеру на hh.ru.
     *
     * @param string $hhResumeId Номер на hh.ru
     * @return Resume|null Резюме либо null, если такого ещё нет (осмысленное «нет»: первая синхронизация)
     */
    private function findByHhId(string $hhResumeId): ?Resume
    {
        foreach ($this->resumesById as $resume) {
            if ($resume->hhResumeId === $hhResumeId) {
                return $resume;
            }
        }

        return null;
    }

    /**
     * Правка резюме.
     *
     * @param string $userId Владелец
     * @param string $resumeId Номер резюме
     * @param string $title Название
     * @param string $text Текст
     * @param bool $isActive Участвует ли в откликах
     * @return bool true, если резюме было
     */
    #[\Override]
    public function update(string $userId, string $resumeId, string $title, string $text, bool $isActive): bool
    {
        if (!isset($this->resumesById[$resumeId])) {
            return false;
        }
        $this->resumesById[$resumeId] = new Resume($resumeId, $this->resumesById[$resumeId]->hhResumeId, $title, $text, $isActive);

        return true;
    }
}
