# План работы Claude над проектом Резонанс

## ТЕКУЩИЙ СТАТУС
- ✅ Шаги 1-3: инфраструктура, Symfony skeleton, миграция
- ✅ Блоки 1-10: backend реализован (см. «Отклонения и ограничения» ниже)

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

## ОТКЛОНЕНИЯ И ОГРАНИЧЕНИЯ РЕАЛИЗАЦИИ

- Не реализованы (вне списка блоков): Kafka-получатели (consumer-циклы с ручным подтверждением, повторами и DLQ), планировщик поиска раз в 5 минут, ежедневная очистка outbox/журнала, команды `app:dlq:replay`, `app:reply:retry`, `app:vacancy:reevaluate`, `app:llm:benchmark`, методы API для резюме, поисковых фраз и `/llm/*`, сам Node-процесс Playwright (контракты — `docs/schemas/sidecar/`).
- Настройки TZ `/settings` разделены по модулям: `/settings` (отбор), `/settings/letter` (письма), `/settings/pacing` (распределение откликов).
- Пометки «плохое письмо» пишутся в `agent_log` (`action = letter_marked_bad`): отдельной таблицы эталонов в схеме нет.
- Агентский `RedisHeartbeatReporter` из плана назван `RedisHeartbeatReader` (читает то, что пишет `Shared\Infrastructure\Redis\RedisHeartbeatReporter`).
- Psalm не подключён: `make lint` запускает только PHPStan (уровень max).
