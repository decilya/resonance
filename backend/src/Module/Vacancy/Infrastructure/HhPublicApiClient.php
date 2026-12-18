<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Infrastructure;

use App\Module\Vacancy\Application\HhAccessDeniedException;
use App\Module\Vacancy\Application\HhApiUnavailableException;
use App\Module\Vacancy\Application\HhRateLimitedException;
use App\Module\Vacancy\Application\VacancySearchGatewayInterface;
use App\Module\Vacancy\Application\VacancySearchPage;
use App\Module\Vacancy\Domain\Vacancy;
use App\Shared\Infrastructure\Resilience\HhRateBucket;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Клиент открытого API hh.ru (api.hh.ru) для поиска вакансий и загрузки их описаний.
 *
 * Превращает внешний формат hh.ru во внутренние объекты, поэтому остальной код
 * не знает про JSON hh.ru. Перед каждым обращением берёт токен из бакета (30 запросов в минуту),
 * а отказы hh.ru переводит в исключения с понятным смыслом.
 */
final readonly class HhPublicApiClient implements VacancySearchGatewayInterface
{
    /** Сколько вакансий просим на страницу (максимум у hh.ru). */
    private const int PAGE_SIZE = 100;

    /** Таймаут обычного запроса к hh.ru, секунд (TZ 13). */
    private const int REQUEST_TIMEOUT_SECONDS = 30;

    /** Пауза по умолчанию при ответе 429 без заголовка Retry-After, секунд (TZ 8.3.5). */
    private const int DEFAULT_RETRY_AFTER_SECONDS = 60;

    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param HhRateBucket $rateBucket Токен-бакет обращений к hh.ru
     * @param string $apiBaseUrl Базовый адрес API, например https://api.hh.ru
     * @param HhJsonReader $json Чтение полей ответа hh.ru
     * @param HhVacancyMapper $mapper Превращение описания вакансии в вакансию
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        private HhRateBucket $rateBucket,
        private string $apiBaseUrl,
        private HhJsonReader $json,
        private HhVacancyMapper $mapper,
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
        foreach ($this->json->listAt($searchResponse, 'items') as $searchItem) {
            $hhVacancyIds[] = $this->json->stringAt($searchItem, 'id');
        }

        return new VacancySearchPage($hhVacancyIds, max(1, $this->json->intAt($searchResponse, 'pages')));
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

        return $this->mapper->fromDetails($details);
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
        } catch (TransportExceptionInterface $networkFailure) {
            throw new HhApiUnavailableException('hh.ru недоступен', 0, $networkFailure);
        }

        $this->failOnErrorStatus($statusCode, $response);

        try {
            /** @var array<string, mixed> $decodedBody */
            $decodedBody = $response->toArray();
        } catch (DecodingExceptionInterface | TransportExceptionInterface $unreadableBody) {
            throw new HhApiUnavailableException('hh.ru вернул неразбираемый ответ', 0, $unreadableBody);
        }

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
}
