<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Infrastructure;

use App\Module\Vacancy\Domain\SalaryRange;
use App\Module\Vacancy\Domain\Vacancy;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Превращает описание вакансии от hh.ru в вакансию предметной области: приводит формат работы и валюту к внутренним
 * значениям, очищает описание от разметки. Кодовое слово здесь не извлекается.
 */
final readonly class HhVacancyMapper
{
    /**
     * @param HhJsonReader $json Чтение полей ответа hh.ru
     */
    public function __construct(private HhJsonReader $json)
    {
    }

    /**
     * Собирает вакансию из описания hh.ru.
     *
     * @param array<string, mixed> $details Описание вакансии (ответ метода /vacancies/{id})
     * @return Vacancy Вакансия без кодового слова
     */
    public function fromDetails(array $details): Vacancy
    {
        $employer = $this->json->mapAt($details, 'employer');
        $salary = $this->json->mapAt($details, 'salary');
        $area = $this->json->mapAt($details, 'area');
        $employment = $this->json->mapAt($details, 'employment');

        return new Vacancy(
            Uuid::v7()->toRfc4122(),
            $this->json->stringAt($details, 'id'),
            $this->json->stringAt($details, 'name'),
            $this->htmlToPlainText($this->json->stringAt($details, 'description')),
            $this->json->nullableStringAt($employer, 'name'),
            $this->json->nullableStringAt($employer, 'id'),
            new SalaryRange(
                $this->json->nullableIntAt($salary, 'from'),
                $this->json->nullableIntAt($salary, 'to'),
                $this->normalizeCurrency($this->json->nullableStringAt($salary, 'currency')),
            ),
            $this->json->nullableStringAt($area, 'name'),
            $this->workFormatOf($details),
            $this->json->nullableStringAt($employment, 'id'),
            $this->json->stringAt($details, 'alternate_url'),
            null,
            new DateTimeImmutable($this->json->stringAt($details, 'published_at')),
        );
    }

    /**
     * Приводит формат работы hh.ru к внутренним значениям remote, office, hybrid.
     * Новое поле work_format приоритетнее старого schedule.
     *
     * @param array<string, mixed> $details Описание вакансии от hh.ru
     * @return string|null Формат работы; null, если hh.ru его не сообщил
     */
    private function workFormatOf(array $details): ?string
    {
        foreach ($this->json->listAt($details, 'work_format') as $format) {
            return match ($this->json->nullableStringAt($format, 'id')) {
                'REMOTE' => 'remote',
                'HYBRID' => 'hybrid',
                'ON_SITE', 'FIELD_WORK' => 'office',
                default => null,
            };
        }

        $scheduleId = $this->json->nullableStringAt($this->json->mapAt($details, 'schedule'), 'id');

        return match ($scheduleId) {
            null => null,
            'remote' => 'remote',
            default => 'office',
        };
    }

    /**
     * Приводит код валюты hh.ru к ISO (у hh.ru рубль — RUR).
     *
     * @param string|null $hhCurrency Код валюты hh.ru
     * @return string|null Код ISO либо null, если валюты нет
     */
    private function normalizeCurrency(?string $hhCurrency): ?string
    {
        return $hhCurrency === 'RUR' ? 'RUB' : $hhCurrency;
    }

    /**
     * Превращает HTML-описание в простой текст: абзацы и пункты — на отдельных строках, без тегов.
     *
     * @param string $html HTML описания вакансии
     * @return string Простой текст
     */
    private function htmlToPlainText(string $html): string
    {
        $withLineBreaks = preg_replace('~</(?:p|li|ul|ol|div|h[1-6])>|<br\s*/?>~i', "\n", $html) ?? $html;
        $withoutTags = html_entity_decode(strip_tags($withLineBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("~\n{3,}~", "\n\n", $withoutTags) ?? $withoutTags);
    }
}
