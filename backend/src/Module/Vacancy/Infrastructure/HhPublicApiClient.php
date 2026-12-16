<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Infrastructure;

use App\Module\Vacancy\Application\HhAccessDeniedException;
use App\Module\Vacancy\Application\HhApiUnavailableException;
use App\Module\Vacancy\Application\HhRateLimitedException;
use App\Module\Vacancy\Application\VacancySearchGatewayInterface;
use App\Module\Vacancy\Application\VacancySearchPage;
use App\Module\Vacancy\Domain\SalaryRange;
use App\Module\Vacancy\Domain\Vacancy;
use App\Shared\Infrastructure\Resilience\HhRateBucket;
use DateTimeImmutable;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Клиент открытого API hh.ru (api.hh.ru) для поиска вакансий и загрузки их описаний.
 *
 * Превращает внешний формат hh.ru во внутренние объекты, поэтому остальной код
 * не знает про JSON hh.ru. Перед каждым обращением берёт токен из бакета (30 запросов в минуту),
 * а отказы hh.ru переводит в исключения с понятным смыслом.
 */
final class HhPublicApiClient implements VacancySearchGatewayInterface
{
    /** Сколько вакансий просим на страницу (максимум у hh.ru). */
    private const PAGE_SIZE = 100;

    /** Таймаут обычного запроса к hh.ru, секунд (TZ 13). */
    private const REQUEST_TIMEOUT_SECONDS = 30;

    /** Пауза по умолчанию при ответе 429 без заголовка Retry-After, секунд (TZ 8.3.5). */
    private const DEFAULT_RETRY_AFTER_SECONDS = 60;

    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param HhRateBucket $rateBucket Токен-бакет обращений к hh.ru
     * @param string $apiBaseUrl Базовый адрес API, например https://api.hh.ru
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly HhRateBucket $rateBucket,
        private readonly string $apiBaseUrl,
    ) {
    }

    /**
     * Запрашивает страницу выдачи, свежие вакансии первыми.
     *
     * @param string $queryText Текст поисковой фразы
     * @param int $pageNumber Номер страницы с нуля
     * @return VacancySearchPage Номера вакансий и число страниц
     * @throws HhRateLimitedException Если бакет пуст или hh.ru ответил 429
     * @throws HhAccessDeniedException Если hh.ru ответил 403
     * @throws HhApiUnavailableException При сетевой ошибке и ответах 5xx
     */
    #[\Override]
    public function searchPage(string $queryText, int $pageNumber): VacancySearchPage
    {
        $searchResponse = $this->requestJson('/vacancies', 'search', [
            'text' => $queryText,
            'page' => $pageNumber,
            'per_page' => self::PAGE_SIZE,
            'order_by' => 'publication_time',
        ]);

        $hhVacancyIds = [];
        foreach ($this->listAt($searchResponse, 'items') as $searchItem) {
            $hhVacancyIds[] = $this->stringAt($searchItem, 'id');
        }

        return new VacancySearchPage($hhVacancyIds, max(1, $this->intAt($searchResponse, 'pages')));
    }

    /**
     * Загружает полное описание вакансии.
     *
     * @param string $hhVacancyId Номер вакансии на hh.ru
     * @return Vacancy Вакансия; кодовое слово не извлечено
     * @throws HhRateLimitedException Если бакет пуст или hh.ru ответил 429
     * @throws HhAccessDeniedException Если hh.ru ответил 403
     * @throws HhApiUnavailableException При сетевой ошибке и ответах 5xx
     */
    #[\Override]
    public function fetchDetails(string $hhVacancyId): Vacancy
    {
        $details = $this->requestJson('/vacancies/' . rawurlencode($hhVacancyId), 'details', []);

        $employer = $this->mapAt($details, 'employer');
        $salary = $this->mapAt($details, 'salary');
        $area = $this->mapAt($details, 'area');
        $employment = $this->mapAt($details, 'employment');

        return new Vacancy(
            Uuid::v7()->toRfc4122(),
            $this->stringAt($details, 'id'),
            $this->stringAt($details, 'name'),
            $this->htmlToPlainText($this->stringAt($details, 'description')),
            $this->nullableStringAt($employer, 'name'),
            $this->nullableStringAt($employer, 'id'),
            new SalaryRange(
                $this->nullableIntAt($salary, 'from'),
                $this->nullableIntAt($salary, 'to'),
                $this->normalizeCurrency($this->nullableStringAt($salary, 'currency')),
            ),
            $this->nullableStringAt($area, 'name'),
            $this->workFormatOf($details),
            $this->nullableStringAt($employment, 'id'),
            $this->stringAt($details, 'alternate_url'),
            null,
            new DateTimeImmutable($this->stringAt($details, 'published_at')),
        );
    }

    /**
     * Делает запрос к API с учётом токен-бакета и разбирает JSON-ответ.
     *
     * @param string $path Путь метода API
     * @param string $rateScope Область лимита: search или details
     * @param array<string, scalar> $query Параметры строки запроса
     * @return array<string, mixed> Разобранный JSON-объект ответа
     * @throws HhRateLimitedException Если бакет пуст или hh.ru ответил 429
     * @throws HhAccessDeniedException Если hh.ru ответил 403
     * @throws HhApiUnavailableException При сетевой ошибке и ответах 5xx
     */
    private function requestJson(string $path, string $rateScope, array $query): array
    {
        $permission = $this->rateBucket->tryAcquire($rateScope);
        if (!$permission->granted) {
            throw new HhRateLimitedException($permission->retryAfterSeconds);
        }

        try {
            $response = $this->httpClient->request('GET', rtrim($this->apiBaseUrl, '/') . $path, [
                'query' => $query,
                'headers' => ['User-Agent' => 'Resonance/1.0', 'Accept' => 'application/json'],
                'timeout' => self::REQUEST_TIMEOUT_SECONDS,
            ]);
            $statusCode = $response->getStatusCode();
        } catch (TransportException $networkFailure) {
            throw new HhApiUnavailableException('hh.ru недоступен', 0, $networkFailure);
        }

        $this->failOnErrorStatus($statusCode, $response);

        /** @var array<string, mixed> $decodedBody */
        $decodedBody = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $decodedBody;
    }

    /**
     * Переводит коды отказа hh.ru в исключения.
     *
     * @param int $statusCode HTTP-код ответа
     * @param ResponseInterface $response Ответ (для заголовка Retry-After)
     * @return void
     * @throws HhRateLimitedException При 429
     * @throws HhAccessDeniedException При 403
     * @throws HhApiUnavailableException При прочих кодах 4xx/5xx
     */
    private function failOnErrorStatus(int $statusCode, ResponseInterface $response): void
    {
        if ($statusCode < Response::HTTP_BAD_REQUEST) {
            return;
        }
        if ($statusCode === Response::HTTP_TOO_MANY_REQUESTS) {
            $retryAfterHeader = $response->getHeaders(false)['retry-after'][0] ?? null;
            throw new HhRateLimitedException(
                $retryAfterHeader !== null && ctype_digit($retryAfterHeader) ? (int) $retryAfterHeader : self::DEFAULT_RETRY_AFTER_SECONDS,
            );
        }
        if ($statusCode === Response::HTTP_FORBIDDEN) {
            throw new HhAccessDeniedException('Открытый API hh.ru отказал в доступе');
        }

        throw new HhApiUnavailableException(sprintf('hh.ru ответил кодом %d', $statusCode));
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
        foreach ($this->listAt($details, 'work_format') as $format) {
            return match ($this->nullableStringAt($format, 'id')) {
                'REMOTE' => 'remote',
                'HYBRID' => 'hybrid',
                'ON_SITE', 'FIELD_WORK' => 'office',
                default => null,
            };
        }

        $scheduleId = $this->nullableStringAt($this->mapAt($details, 'schedule'), 'id');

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

    /**
     * Читает обязательную строку из ответа hh.ru.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return string Значение
     * @throws HhApiUnavailableException Если поля нет или оно не строка
     */
    private function stringAt(array $source, string $field): string
    {
        $value = $source[$field] ?? null;
        if (is_int($value)) {
            return (string) $value;
        }
        if (!is_string($value)) {
            throw new HhApiUnavailableException(sprintf('В ответе hh.ru нет строкового поля %s', $field));
        }

        return $value;
    }

    /**
     * Читает необязательную строку из ответа hh.ru.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return string|null Значение или null, если поля нет
     */
    private function nullableStringAt(array $source, string $field): ?string
    {
        $value = $source[$field] ?? null;

        return is_string($value) || is_int($value) ? (string) $value : null;
    }

    /**
     * Читает обязательное целое из ответа hh.ru.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return int Значение
     * @throws HhApiUnavailableException Если поля нет или оно не целое
     */
    private function intAt(array $source, string $field): int
    {
        $value = $source[$field] ?? null;
        if (!is_int($value)) {
            throw new HhApiUnavailableException(sprintf('В ответе hh.ru нет целого поля %s', $field));
        }

        return $value;
    }

    /**
     * Читает необязательное целое из ответа hh.ru.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return int|null Значение или null, если поля нет
     */
    private function nullableIntAt(array $source, string $field): ?int
    {
        $value = $source[$field] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * Читает вложенный объект; отсутствующий (null) превращает в пустой.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return array<array-key, mixed> Вложенный объект либо пустой массив
     */
    private function mapAt(array $source, string $field): array
    {
        $value = $source[$field] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * Читает массив вложенных объектов.
     *
     * @param array<array-key, mixed> $source Объект ответа
     * @param string $field Имя поля
     * @return list<array<array-key, mixed>> Элементы-объекты; не-объекты отбрасываются
     */
    private function listAt(array $source, string $field): array
    {
        $value = $source[$field] ?? null;
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, 'is_array'));
    }
}
