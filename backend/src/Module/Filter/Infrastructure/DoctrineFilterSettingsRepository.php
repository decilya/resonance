<?php

declare(strict_types=1);

namespace App\Module\Filter\Infrastructure;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\FilterSettingsRepositoryInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Настройки отбора в таблице user_settings (общая с настройками писем и распределения: у каждого модуля свои столбцы).
 */
final class DoctrineFilterSettingsRepository implements FilterSettingsRepositoryInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Читает настройки; без записи — «без ограничений», модель включена (значения по умолчанию таблицы).
     *
     * @param string $userId UUID владельца
     * @return FilterSettings Настройки отбора
     */
    #[\Override]
    public function get(string $userId): FilterSettings
    {
        $row = $this->connection->fetchAssociative(
            'SELECT min_salary, salary_not_specified, cities, work_formats, employment_types, stop_words, excluded_companies, ai_filter_enabled, ai_filter_prompt
             FROM user_settings WHERE user_id = :userId',
            ['userId' => $userId],
        );
        if ($row === false) {
            return new FilterSettings(null, true, [], [], [], [], [], true, '');
        }
        $settingsRow = new TypedRow($row);

        return new FilterSettings(
            $settingsRow->nullableInt('min_salary'),
            $settingsRow->bool('salary_not_specified'),
            $settingsRow->stringList('cities'),
            $settingsRow->stringList('work_formats'),
            $settingsRow->stringList('employment_types'),
            $settingsRow->stringList('stop_words'),
            $settingsRow->stringList('excluded_companies'),
            $settingsRow->bool('ai_filter_enabled'),
            $settingsRow->string('ai_filter_prompt'),
        );
    }

    /**
     * Сохраняет настройки: создаёт запись или обновляет только столбцы отбора.
     *
     * @param string $userId UUID владельца
     * @param FilterSettings $settings Настройки отбора
     * @return void
     */
    #[\Override]
    public function save(string $userId, FilterSettings $settings): void
    {
        $this->connection->executeStatement(
            'INSERT INTO user_settings (
                 user_id, min_salary, salary_not_specified, cities, work_formats, employment_types,
                 stop_words, excluded_companies, ai_filter_enabled, ai_filter_prompt
             ) VALUES (
                 :userId, :minSalary, :allowUnspecified, CAST(:cities AS jsonb), CAST(:workFormats AS jsonb), CAST(:employmentTypes AS jsonb),
                 CAST(:stopWords AS jsonb), CAST(:excludedCompanies AS jsonb), :aiEnabled, :aiPrompt
             )
             ON CONFLICT (user_id) DO UPDATE SET
                 min_salary = EXCLUDED.min_salary,
                 salary_not_specified = EXCLUDED.salary_not_specified,
                 cities = EXCLUDED.cities,
                 work_formats = EXCLUDED.work_formats,
                 employment_types = EXCLUDED.employment_types,
                 stop_words = EXCLUDED.stop_words,
                 excluded_companies = EXCLUDED.excluded_companies,
                 ai_filter_enabled = EXCLUDED.ai_filter_enabled,
                 ai_filter_prompt = EXCLUDED.ai_filter_prompt,
                 updated_at = NOW()',
            [
                'userId' => $userId,
                'minSalary' => $settings->minSalary,
                'allowUnspecified' => $settings->allowUnspecifiedSalary,
                'cities' => json_encode($settings->cities, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'workFormats' => json_encode($settings->workFormats, JSON_THROW_ON_ERROR),
                'employmentTypes' => json_encode($settings->employmentTypes, JSON_THROW_ON_ERROR),
                'stopWords' => json_encode($settings->stopWords, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'excludedCompanies' => json_encode($settings->excludedCompanies, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'aiEnabled' => $settings->aiFilterEnabled,
                'aiPrompt' => $settings->aiFilterPrompt,
            ],
            ['allowUnspecified' => ParameterType::BOOLEAN, 'aiEnabled' => ParameterType::BOOLEAN],
        );
    }
}
