# План работы Claude над проектом Резонанс

## ТЕКУЩИЙ СТАТУС
- ✅ Шаги 1-3: инфраструктура, Symfony skeleton, миграция
- ✅ Блоки 1-10: библиотечный слой backend реализован; по ревью 7097ddb исправлены баги и замечания (блок «Ревью» ниже)
- ✅ Блок 14 (схема, ADR-008), Dockerfile (pcntl, bcmath), Psalm в `make lint`: сделано
- ✅ Блок 11, каркас получателя: цикл, повторы с паузами, очередь необработанных, остановка по сигналу, переработка, `app:consume`
- ⏳ Блоки 11 (остальное), 12-17: до работающего продукта (см. «Дальнейшие шаги» ниже)

## ПОСЛЕДОВАТЕЛЬНОСТЬ РАБОТЫ

Claude работает блок за блоком. Каждый блок завершается:
1. TDD (красная → зелёная → рефакторинг)
2. `make test` — зелёный
3. `make lint` — без ошибок
4. Код-ревью по чек-листу
5. Коммит и push

### Блок 1: Auth модуль (шаги 4-5)

**Цель:** Шифрование сессий hh.ru, ротация ключей, промпт как код.

**Файлы:**
- tests: EncryptedSessionBlobTest, SodiumSessionCipherTest, RotateEncryptionKeyHandlerTest, PromptAsCodeTest
- src: EncryptedSessionBlob, SessionCipherInterface, HhSession, HhSessionRepositoryInterface, SodiumSessionCipher, SessionDecryptionFailedException, LegacyCiphersProvider, DoctrineHhSessionRepository, HhSessionRecord, RotateEncryptionKeyHandler, RotateEncryptionKeyCommand, LetterPrompt

**Критерий готовности:** Все тесты зелёные, lint чистый, коммит запушен.

### Блок 2: Интеграционный тест и надёжность (шаг 6)

**Цель:** Интеграционный тест репозитория, heartbeat, correlation logger, rate limiter.

**Файлы:**
- tests: DoctrineHhSessionRepositoryTest
- src: RedisHeartbeatReporter, CorrelationLogger, HhRateBucket

**Критерий готовности:** Интеграционный тест проходит против реальной базы, lint чистый, коммит запушен.

### Блок 3: Outbox (шаг 7)

**Цель:** Надёжная публикация событий в Kafka с захватом аренды.

**Файлы:**
- src: OutboxRecorder, OutboxPublisherCommand, LeaseClaimRepository
- tests: OutboxPublisherTest

**Критерий готовности:** Интеграционный тест: двойной запуск даёт одно сообщение, lint чистый, коммит запушен.

### Блок 4: Vacancy модуль (шаг 8)

**Цель:** Парсинг вакансий hh.ru, дедупликация, извлечение кодового слова.

**Файлы:**
- src: Vacancy, SalaryRange, CodeWordExtractor, ParseSearchHandler, HhPublicApiClient, DoctrineVacancyRepository
- tests: для всех классов

**Критерий готовности:** Unit + integration тесты зелёные, lint чистый, коммит запушен.

### Блок 5: Filter модуль (шаг 9)

**Цель:** Жёсткие правила фильтрации + AI-оценка через Ollama.

**Файлы:**
- src: HardFilterRuleInterface, 6 правил (MinimumSalary, City, WorkFormat, Employment, StopWord, ExcludedCompany), FilterVacancyHandler, AiVacancyFilterInterface, OllamaAiVacancyFilter
- tests: для каждого правила + handler

**Критерий готовности:** Все правила покрыты тестами, lint чистый, коммит запушен.

### Блок 6: Letter модуль (шаг 10)

**Цель:** Генерация писем через LLM с валидацией и fallback-цепочкой.

**Файлы:**
- src: LetterValidator, PromptBuilder, GenerateLetterHandler, LlmProviderInterface, OllamaLlmProvider, DeepSeekLlmProvider, FallbackLlmProvider
- tests: для всех классов

**Критерий готовности:** Unit + integration тесты с моками LLM зелёные, lint чистый, коммит запушен.

### Блок 7: Reply модуль (шаг 11)

**Цель:** Отправка откликов с пейсингом и скользящим окном.

**Файлы:**
- src: PacingStrategy, ReplyStatus, SendReplyHandler, SidecarHhReplyClient, RedisSlidingReplyWindow
- tests: для всех классов

**Критерий готовности:** Unit + integration тесты зелёные, lint чистый, коммит запушен.

### Блок 8: Message модуль (шаг 12)

**Цель:** Опрос входящих сообщений, классификация, Telegram-уведомления.

**Файлы:**
- src: MessageClassifier, PollMessagesHandler, SidecarNegotiationsClient, TelegramNotifier
- tests: для всех классов

**Критерий готовности:** Unit + integration тесты зелёные, lint чистый, коммит запушен.

### Блок 9: Dashboard и Agent модули (шаг 13)

**Цель:** Статистика, управление помощником, heartbeat, lag-репортёр.

**Файлы:**
- src: StatsQueryHandler, ChartQueryHandler, FilterStatsQueryHandler, StartAgentHandler, StopAgentHandler, AgentStatusQueryHandler, KafkaLagReporter, RedisHeartbeatReporter
- tests: для всех классов

**Критерий готовности:** Unit + integration тесты зелёные, lint чистый, коммит запушен.

### Блок 10: UI контроллеры (шаг 14)

**Цель:** REST API для всех модулей.

**Файлы:**
- src: ConnectController, ImportController, VacancyController, SettingsController, LetterSettingsController, ReplyController, DashboardController, AgentController
- DTO и Request-классы
- tests: для всех контроллеров

**Критерий готовности:** Unit тесты с моками Handler зелёные, lint чистый, коммит запушен.

## КОМАНДЫ ПРОВЕРКИ

После каждого блока:
```bash
make test          # unit-тесты
make test-all      # все тесты
make lint          # phpstan + psalm
docker compose exec php php bin/console cache:clear --env=prod
```

## ЗАПРЕТЫ

- Не выполнять git force-push, reset --hard, удаление коммитов
- Не править код вне текущего блока
- Не создавать DTO ради двух полей
- Не использовать app()/resolve()/container->get() в бизнес-коде
- Не писать сырой SQL вне Infrastructure
- Не использовать union-типы в возвращаемых значениях
- Не возвращать null вместо DTO со статусом

## АВТОНОМНОСТЬ

Claude работает автономно, без остановок и вопросов по мелочам. Принимает решения сам, оптимально.

**Остановиться и спросить пользователя ТОЛЬКО если:**
- Тест не проходит после 5 попыток (не 3)
- Нужен доступ к внешним сервисам, которых нет (hh.ru credentials, Ollama не отвечает)
- Архитектурное решение меняет ТЗ (добавить новый модуль, изменить схему БД, поменять топологию Kafka)
- Обнаружена ошибка в самом ТЗ (противоречие, невозможная комбинация требований)

**НЕ спрашивать:**
- Какой стиль кода выбрать — выбирай оптимальный
- Как назвать переменную/метод — выбирай по стандартам
- Какой паттерн применить — выбирай по SOLID и контексту
- Нужно ли разбить класс — разбивай сам, если растёт
- В каком порядке создавать файлы внутри блока — выбирай оптимальный

## РЕВЬЮ 7097ddb: ЧТО ИСПРАВЛЕНО

- Окно откликов: место возвращается и при отказе hh.ru по пределу; данные входа берутся до резервирования места.
- Повторы: `RetrySchedule` (30 с и 5 мин + 0–5 с, затем очередь необработанных), исход `DeadLettered`, номер попытки в `SendReplyCommand`.
- Outbox: захват с `FOR UPDATE SKIP LOCKED` (ADR-003) и настоящим тестом гонки; припаркованные считаются отдельно, есть `app:outbox:requeue-parked` и `app:maintenance:purge`; порядок по `created_at, id` (UUID v7).
- Отбор: оценка пары проверяется до вызова модели; письма: повторная доставка не пишет второе событие.
- Бюджет: резерв проверяется и занимается атомарно (Lua), цена на каждый источник (ADR-006).
- Журнал: маскировка в тексте исключений, узкий список секретных ключей, `LOCK_EX`; продюсер Kafka сопоставляет отчёт доставки по `opaque`.
- Единый источник пределов (`app.daily_reply_limit`, `app.soft_daily_reply_limit`); в сводке добавлено «за 24 часа» рядом с «сегодня».
- Валидатор писем не режет по «т.д.», «млн.», «3.5»; ручной импорт показывается как `connectionMethod: import`; `negotiationId` может быть пустым без подмены строкой.
- Единый стиль хранилищ — DBAL (ADR-007); `TransactionRunnerInterface::run` возвращает результат (нет переменных по ссылке).

## ДАЛЬНЕЙШИЕ ШАГИ

Порядок важен: без блоков 11 и 12 продукт не работает, как бы ни был зелёным набор тестов.

### Блок 11 (P0): исполнители конвейера и повторы
Готово — каркас получателя (`Shared/Application/Messaging`, `Shared/Infrastructure/Kafka`):
- [x] Цикл с ручным подтверждением после действия, повторы через `reply.send.retry` (заголовки attempt, not-before, source-topic, error-code/text, attempt-history; паузы 30 с и 5 мин + 0–5 с), очередь необработанных (`dlq.reply.send` для `letter.generated`, `dlq.letter.generate` для `vacancy.filtered`) с уведомлением, отсрочка без потери (`pausePartitions`), сердцебиение раз в 30 с, переработка по 500 сообщений / 3600 с / 128 МБ, сквозной номер из заголовков, остановка по SIGTERM/SIGINT без потери сообщения, cooperative-sticky. Команда `app:consume {group}`; группы: vacancy-parser, vacancy-filter, letter-writer, reply-sender, retry-handler.
- Проверено: юнит-тесты цикла; интеграционные против настоящего Kafka (неподтверждённое сообщение читается заново, отсрочка); живой запуск и остановка по SIGTERM в контейнере.
- Известная особенность: при cooperative-sticky закрытый получатель освобождает группу не мгновенно, а по `session.timeout.ms` (10 с) — подтверждено опытом.

Осталось:
- [ ] Обработчики сообщений модулей (метка `app.message_handler`, адаптеры «сообщение → обработчик действия → ConsumeOutcome»): поиск (`vacancy.search.request` → `ParseSearchHandler`; 429 → `postpone`), отбор (`vacancy.parsed` → `FilterVacancyHandler`; нужны владелец, настройки, вакансия), письма (`vacancy.filtered` → `GenerateLetterHandler`; нужен поставщик активного резюме, `LlmSpendLimitReached` → `postpone` 1 ч), отклики (`letter.generated` → `SendReplyHandler`; `Postponed` → `postpone`, `RetryLater` → `retry`, `DeadLettered` → `deadLetter`). Пока обработчиков нет, `app:consume` отправит любое сообщение в очередь необработанных как «нет обработчика».
- [ ] Планировщик `app:scheduler:run` (поиск по включённым фразам раз в 5 минут через outbox, опрос переписки раз в 5 минут, ежедневная очистка в 04:00 по Москве, `AgentState::recordCycle()`), хранилище поисковых фраз.
- [ ] Сервисы в `docker-compose.yml`: отправитель событий, планировщик, по получателю на группу; `stop_grace_period`, лимиты памяти, проверки живости.
- [ ] Команды ручного вмешательства: `app:dlq:replay`, `app:reply:retry`, `app:vacancy:reevaluate`, `app:llm:benchmark`.
- [ ] Сквозные тесты: остановка посреди сообщения → повторная обработка без второго отклика; цикл «поиск → отклик» против заглушек (в памяти) и против hh-stub (нужен блок 12).

### Блок 12 (P0): вспомогательный браузерный процесс (Node + Playwright)
- [ ] Методы по схемам из `docs/schemas/sidecar/`: `/auth/start`, `/auth/verify`, `/auth/check`, `/replies/send`, `/negotiations/messages`, получение резюме; не более двух контекстов, паузы 300–900 мс, московский пояс и русская локаль, таймауты 30/60 с, признак `captcha`.
- [ ] Адреса элементов в `selectors.json`, уведомление при падении шага.
- [ ] Контрактные тесты PHPUnit против заглушки (`hh-stub`) и страницы заглушки для входа, отклика и переписки.

### Блок 13: гейты качества
- [x] Psalm 6 (уровень 2, `psalm.xml`) подключён в `make lint`; PHPStan идёт в один процесс (лимит памяти контейнера 512 МБ).
- [ ] `composer audit` сообщает 40 уведомлений безопасности по 11 пакетам — разобрать и обновить зависимости.
- [ ] Покрытие (pcov/xdebug): домен ≥ 95%, действия ≥ 90%, обеспечение ≥ 70%, всего ≥ 80%; Trivy; сборка контейнеров в CI.
- [ ] Весь набор проверок — не дольше 5 минут (сейчас PHPStan идёт в один процесс из-за лимита памяти контейнера 512 МБ).

### Блок 14: изменения схемы
- [x] Сделано, см. ADR-008. Осталось по схеме: отметка «код-слово исправлено вручную», если понадобится сводке.

### Блок 15: недостающий API и доработки модулей
- [ ] Резюме (`GET /resumes`, `POST /resumes/sync`, `PUT /resumes/{id}`), поисковые фразы (`GET/POST/DELETE /search-queries`), `/llm/providers`, `/llm/test-letter`, `/llm/test-filter`.
- [ ] Запасные источники Groq и Qwen DashScope (по образцу DeepSeek, цена в `services.yaml`).
- [ ] Кэш оценки моделью на сутки (TZ 8.5.6), ночной прогон 20 эталонов (порог 85%), пометка недоступной модели.
- [ ] Единый `/settings` по ТЗ — собрать из трёх модулей на уровне API-шлюза либо зафиксировать разделение в OpenAPI.
- [ ] Показ в сводке причин «зарплата в другой валюте не проверялась».

### Блок 16: интерфейс
- [ ] React-страницы (подключение, сводка, вакансии, отклики, настройки, письма, помощник), Zod-описания ответов, подписка на данные, граница ошибок, Vitest + Testing Library.
- [ ] Целостные сценарии Playwright против заглушки hh.ru.

### Блок 17: документация и эксплуатация
- [ ] README с запуском (сейчас 77 байт), OpenAPI для `/api/v1`, AsyncAPI и JSON Schema событий, `docs/kafka-notes.md` (10 пунктов учебного плана), runbook по приложению Г, ежемесячное учебное восстановление из копии.

## ОТКЛОНЕНИЯ И ОГРАНИЧЕНИЯ РЕАЛИЗАЦИИ

- Настройки TZ `/settings` разделены по модулям: `/settings` (отбор), `/settings/letter` (письма), `/settings/pacing` (распределение откликов).
- Пометки «плохое письмо» пишутся в `letter_reference_samples` (ADR-008).
- Агентский `RedisHeartbeatReporter` из плана назван `RedisHeartbeatReader` (читает то, что пишет `Shared\Infrastructure\Redis\RedisHeartbeatReporter`).
- Образ php теперь с `pcntl` и `bcmath` (в `backend/Dockerfile`). Локально без сети пересобрать образ целиком нельзя: образ `resonance-php` дособран поверх прежнего, при обычной сборке с сетью результат тот же.
- Node-процесс Playwright: в образе нет браузеров и нет доступа к npm, поэтому блок 12 нельзя проверить сквозным запуском до появления сети.
