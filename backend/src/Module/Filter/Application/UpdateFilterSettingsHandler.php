<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\FilterSettingsRepositoryInterface;

/**
 * Сохраняет настройки отбора, предварительно наводя порядок в списках:
 * пробелы по краям убираются, пустые записи и повторы (без учёта регистра) отбрасываются.
 */
final class UpdateFilterSettingsHandler
{
    /**
     * @param FilterSettingsRepositoryInterface $settings Хранилище настроек
     */
    public function __construct(private readonly FilterSettingsRepositoryInterface $settings)
    {
    }

    /**
     * Нормализует и сохраняет настройки.
     *
     * @param UpdateFilterSettingsCommand $command Владелец и новые настройки
     * @return FilterSettings Сохранённые настройки
     */
    public function updateSettings(UpdateFilterSettingsCommand $command): FilterSettings
    {
        $incoming = $command->settings;
        $normalized = new FilterSettings(
            $incoming->minSalary,
            $incoming->allowUnspecifiedSalary,
            $this->cleanList($incoming->cities),
            $this->cleanList($incoming->workFormats),
            $this->cleanList($incoming->employmentTypes),
            $this->cleanList($incoming->stopWords),
            $this->cleanList($incoming->excludedCompanies),
            $incoming->aiFilterEnabled,
            $incoming->aiFilterPrompt,
        );

        $this->settings->save($command->userId, $normalized);

        return $normalized;
    }

    /**
     * Убирает пробелы, пустые записи и повторы без учёта регистра, сохраняя порядок первых вхождений.
     *
     * @param list<string> $entries Записи списка
     * @return list<string> Очищенный список
     */
    private function cleanList(array $entries): array
    {
        $cleaned = [];
        $seen = [];
        foreach ($entries as $entry) {
            $trimmedEntry = trim($entry);
            $comparableEntry = mb_strtolower($trimmedEntry);
            if ($trimmedEntry === '' || isset($seen[$comparableEntry])) {
                continue;
            }
            $seen[$comparableEntry] = true;
            $cleaned[] = $trimmedEntry;
        }

        return $cleaned;
    }
}
