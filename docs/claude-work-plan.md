# План работы Claude над проектом Резонанс

## ТЕКУЩИЙ СТАТУС
- ✅ Шаги 1-3: инфраструктура, Symfony skeleton, миграция
- ✅ Блоки 1-10: библиотечный слой backend реализован; по ревью 7097ddb исправлены баги и замечания (блок «Ревью» ниже)
- ✅ Блок 14 (схема, ADR-008), Dockerfile (pcntl, bcmath), Psalm в `make lint`: сделано
- ✅ Блок 11, каркас получателя: цикл, повторы с паузами, очередь необработанных, остановка по сигналу, переработка, `app:consume`
- ✅ Блок 11 целиком: адаптеры сообщений, планировщик, сервисы compose, команды вмешательства, сквозной тест на PostgreSQL; опыты по Kafka (10 из 10 пунктов в `docs/kafka-notes.md`)
- ✅ Блок 12 (кроме проверки в браузере): HTTP-контракт процесса и PHP-клиенты проверены, браузерные сценарии не запускались
- ⏳ Блоки 13-17: до работающего продукта (см. «Дальнейшие шаги» ниже)

## ПОСЛЕДОВАТЕЛЬНОСТЬ РАБОТЫ

Claude работает блок за блоком. Каждый блок завершается:
1. TDD (красная → зелёная → рефакторинг)
2. `make test` — зелёный
3. `make lint` — без ошибок
4. Код-ревью по чек-листу и «Код-ревью сеньора» (код объясняет себя сам: имена, типы, структура; ИИ-слоп, оверинжиниринг, методы-прокладки, нечитаемый код, лишние `if` и `null`, дубли, современные практики Symfony; см. `docs/claude-system-prompt.md`) — после каждого пункта задачи и перед любым коммитом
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

Сделано (вторая часть блока):
- [x] Адаптеры сообщений в `Module/*/UI/Messaging/` (метка `app.message_handler` ставится автоматически): `ParseSearchMessageHandler` (429 → отложить на `Retry-After`, недоступность → повтор, отказ в доступе → очередь), `FilterVacancyMessageHandler` (владелец, вакансия, настройки; модель недоступна → повтор, неверный ответ → очередь), `GenerateLetterMessageHandler` (`passed=false` → готово; нет активного резюме → очередь; предел расходов → отложить на час; модель недоступна → повтор; письмо не прошло проверку → очередь), `SendReplyMessageHandler` (Sent/AlreadyProcessed/Duplicate → готово; Postponed → отложить; RetryLater → повтор; DeadLettered/Failed → очередь; номер попытки из заголовка).
- [x] Поставщик активного резюме (`ActiveResumeProviderInterface`, `DbalActiveResumeProvider` по таблице `resumes`) и хранилище поисковых фраз (`SearchQueryRepositoryInterface`, `DbalSearchQueryRepository`).
- [x] Планировщик `app:scheduler:run` (`Module/Agent`): `Scheduler` + `SchedulerLoop`, расписания `IntervalSchedule` и `DailySchedule`, задачи `SearchRequestsTask` (раз в 5 минут, событие `vacancy.search.request` на каждую включённую фразу через outbox), `PollMessagesTask` (раз в 5 минут), `PurgeTask` (04:00 по Москве, тот же `ExpiredDataPurger`, что и у `app:maintenance:purge`); поиск и опрос идут только при включённом помощнике, их срок не «сгорает» (после включения идут сразу); каждая успешная задача помощника отмечает цикл (`AgentState::recordCycle()`); сердцебиение `scheduler`; остановка по SIGTERM между проходами. Проверено вживую.
- [x] `docker-compose.yml`: `outbox-publisher`, `scheduler`, `consumer-vacancy-parser`, `consumer-vacancy-filter`, `consumer-letter-writer`, `consumer-reply-sender`, `consumer-retry-handler` (общий образ `resonance-php`, `restart: unless-stopped`, `stop_grace_period: 130s`, лимит памяти 256 МБ, ожидание здорового Kafka, завершённого `kafka-init`, PostgreSQL и Redis). `docker compose config` чист; все семь сервисов подняты вживую, сердцебиения в Redis появились за 25 секунд, остановка всех — около 11 секунд.
- [x] Команды вмешательства: `app:dlq:replay {topic}`, `app:reply:retry {replyId}`, `app:vacancy:reevaluate {vacancyId}` (прежняя оценка снимается, новая пишет новое событие).
- [x] Сквозной тест `EndToEndPipelineTest` на настоящем PostgreSQL (настоящие обработчики, адаптеры, цикл получателя, outbox; заглушки: hh.ru, модели, окно, Kafka): поиск → вакансия → отбор → письмо → отправка; повторная доставка каждого этапа и обрыв между отправкой и подтверждением не дают второго отклика; временная неудача идёт через топик повторов и отправляет отклик один раз. Проверено мутацией (без защиты от повторной отправки тест падает).
- [x] `RdKafkaMessageSource::commit` не падает, если группа перераспределила разделы за время обработки (найдено опытом п. 4).

Оставшиеся пробелы блока 11 (не блокируют сквозной цикл, но их нужно знать):
- [ ] `app:llm:benchmark` — оставлен на блок 15 по решению владельца.
- [ ] Уведомление владельцу, когда исчерпан предел расходов на платные модели (TZ 12): адаптер откладывает сообщение на час, но не уведомляет (на каждое сообщение уведомление было бы шумом; нужна одна отметка на срок).
- [ ] Очередей необработанных для `vacancy.search.request` и `vacancy.parsed` нет (их нет и в топологии ТЗ): отказ в доступе и отсутствие вакансии журналируются на уровне `critical` и уведомляют владельца, сообщение отбрасывается. Добавление очередей меняет топологию Kafka — решение за владельцем.
- [ ] Проверки живости контейнеров (`healthcheck`) для рабочих процессов не заданы: сердцебиения есть в Redis и показываются в сводке, но Docker о них не знает. `outbox-publisher` не обрабатывает SIGTERM (завершается сразу): безопасно, потому что захват с арендой отдаёт непубликованные события заново.
- [ ] Формат `resumes.content_json` не зафиксирован: поставщик берёт строковое поле `text`, иначе передаёт модели весь JSON. Окончательный формат определится вместе с получением резюме (блок 12) и API резюме (блок 15).
- [ ] Против hh-stub (нужен блок 12) цикл «поиск → отклик» не прогонялся: сквозной тест идёт на заглушках в памяти.
- [ ] Тест `AgentInfrastructureTest` пишет сообщения в настоящую `dlq.letter.generate` (сейчас 22 записи без заголовков): перед боевым запуском очистить топик; `app:dlq:replay` такие записи пропускает.
- [ ] Повторная оценка (`app:vacancy:reevaluate`) снимает старую оценку до вызова модели: если модель недоступна, оценки нет, пока команду не повторят.

### Блок 12 (P0): вспомогательный браузерный процесс (Node + Playwright)
Сделано (`playwright-sidecar/`):
- [x] HTTP-слой без внешних зависимостей (`src/app.ts`): `/auth/start`, `/auth/verify`, `/auth/check`, `/replies/send`, `/negotiations/messages`, `/resumes/list` (новый метод, схема `docs/schemas/sidecar/resumes.schema.json` — предложение контракта, PHP-клиента пока нет), `/health`. Проверка формы запроса до очереди (400), не более двух окружений одновременно (`ContextLimiter`, место освобождается только когда работа реально закончилась), таймауты 30/60 с, капча и устаревший вход — признаками в ответе, сломанный шаг и таймаут — `status: error` и уведомление в Telegram (`TelegramStepFailureNotifier`), текст исключений, письма и данные входа в ответ и уведомление не попадают. Процесс не хранит состояние.
- [x] Драйвер за интерфейсом `HhDriver`: `PlaywrightDriver` (окружение на запрос, московский пояс, `ru-RU`, окно 1366×768, снятый `navigator.webdriver`, паузы 300–900 мс между действиями, адреса из `selectors.json`) и `StubDriver` (детерминированные ответы без браузера для контрактных тестов).
- [x] `src/hh/selectors.json` (настоящий hh.ru, **не проверен**, помечен `"verified": false`) и `selectors.stub.json` (для `hh-stub`); тест следит, чтобы наборы ключей совпадали.
- [x] Страницы `hh-stub/html/`: вход (код `000000`, капча по контакту на `0001`, ожидающий вход помнится в cookie `pending`), вакансия (`?state=applied|limit|captcha`), переписка, резюме.
- [x] Тесты процесса (`make sidecar-test`, 19 тестов Node, запуск в образе `resonance-playwright`): формы запросов и ответов проверяются по настоящим схемам из `docs/schemas/sidecar/` (с самопроверкой проверяющей функции), отображение сбоев драйвера, таймаут, лимит двух окружений, настоящие и заглушечные селекторы.
- [x] Контрактные тесты PHPUnit `SidecarContractTest`: настоящие `SidecarHhAuthClient`, `SidecarHhReplyClient`, `SidecarNegotiationsClient` против процесса с `SIDECAR_DRIVER=stub` (сервис `playwright-stub`, профиль `e2e`: `make sidecar-stub`); без запущенного сервиса тесты пропускаются. Все исходы схем разбираются PHP-клиентами верно.
- [x] Chromium: установка в `Dockerfile` при сборке и докачка при старте сервиса `playwright` в именованный том `playwright-browsers` (`npx playwright install chromium || ...`, без сети процесс всё равно поднимается, сценарии браузера отвечают ошибкой с подсказкой); `make sidecar-browsers` — установить вручную в работающий контейнер, `npm run browsers` — на хосте. Без сети старт занимает лишнюю минуту на неудачную докачку.

Проверено в настоящем Chromium (`make sidecar-e2e`, `browser.e2e.ts`): все методы `PlaywrightDriver` против страниц `hh-stub` — вход по коду (неверный код, капча, восстановление ожидающего входа по cookies между `/auth/start` и `/auth/verify`), проверка входа, отклик (`sent` с номером переписки, `duplicate`, `limit`, `captcha`), переписка, резюме. Браузеры в именованном томе `playwright-browsers`; образ `resonance-playwright` для этого прогона пересобирать не пришлось (исходники монтируются, Chromium скачан отдельно: из контейнеров DNS нестабилен).

Сверка с живым hh.ru (2026-12-18, браузер владельца со входом, только чтение и только имена атрибутов, «Откликнуться» не нажималось):
- Подтверждено: признак входа (меню `mainmenu_profileAndResumes`, `mainmenu_vacancyResponses`), кнопка отклика `vacancy-response-link-top`, список резюме на `/applicant/profile/me` (карточка `data-qa="resume"`, заголовок `resume-title`, номер резюме — хеш в ссылке `/resume/<хеш>`; драйвер теперь берёт номер из ссылки).
- Опровергнуто и исправлено: `/applicant/resumes` перенаправляет в профиль; пункта меню `mainmenu_myResumes` нет.
- Опровергнуто, но не исправлено: переписка. Список `/applicant/negotiations` не содержит ссылок на переписку, чат открывается кнопкой `open_chat` в iframe чужого происхождения `chatik.hh.ru`, страница чата без параметров не открывается; ссылка `/applicant/negotiations/item?topicId=` и разметка сообщений в `selectors.json` — предположения. Нужен другой способ чтения сообщений (страница чата с параметрами из iframe либо внутренний JSON-запрос чата).
- Форма входа сверена 2026-12-18 (выход из аккаунта, только чтение, данные не вводились, «Дальше» и «Войти» на шагах контакта и пароля не нажимались): три шага — выбор типа аккаунта (`account-type-cards`, карточка `APPLICANT`, `submit-button`), контакт (радио `credential-type-phone`/`credential-type-email`, поле телефона принимает национальный номер без кода страны, почты — `applicant-login-input-email`, `submit-button` «Дальше», `expand-login-by-password`), пароль (`applicant-login-input-password`, `submit-button`, `expand-login-by-code-text`). Найдены и исправлены расхождения: пропущен шаг выбора типа аккаунта, регистр `credential-type-*`, номер телефона нужно без кода страны. Драйвер и заглушка обновлены, Chromium-тест проходит.
- Не проверено: сообщение при неверном пароле (предположительно `form-helper-error`, этот элемент на странице есть), поле кода из сообщения (`applicant-login-input-otp`) и его ошибка (код приходит только после «Дальше», то есть после отправки сообщения), окно отклика (письмо, выбор резюме, успех, предел), капча настоящего сайта, текст резюме (лежит на `/resume/<хеш>`, драйвер пока возвращает пустой `text`).

Остаётся:
- [ ] Чтение сообщений чата: найден рабочий путь (проверено 2026-12-18 в браузере владельца, только структура ответа): `GET https://chatik.hh.ru/chatik/api/chat_data?chatId=<номер чата>` с cookies сессии отдаёт JSON `chat.messages.items[]` (`id`, `creationTime` ISO, `text`, `participantId`, `type`), `chat.messages.hasMore`, `chat.currentParticipantId` (своё сообщение — `participantId` совпадает с ним), `chat.resources.NEGOTIATION_TOPIC[0]` и `VACANCY[0]`. Осталось: (а) узнать, как по отклику получить номер чата (он не совпадает с номером переписки; в списке `/applicant/negotiations` его нет, чат открывается кнопкой `open_chat`), (б) убедиться, что процесс может звать этот адрес через `context.request` с cookies из `storageState` (общий домен `.hh.ru`), (в) определить, как отличить работодателя от бота и системные сообщения (`participantDisplay`, `type`), (г) пагинация по `hasMore`, (д) поменять `/negotiations/messages` на этот путь и ключ `hhNegotiationId` на номер чата. По решению владельца (2026-12-18) добавлен второй способ входа — по логину и паролю (см. ниже); пароль не хранится.
- [ ] Текст резюме со страницы `/resume/<хеш>`.
- [ ] Форма входа, окно отклика и капча: нужен выход из аккаунта (или второй профиль браузера) и тестовые отклики; нажимать «Откликнуться» вслепую не буду.
- [ ] Цикл «поиск → отклик» с PHP, процессом и браузером целиком против `hh-stub` не прогонялся.
- [ ] Получение резюме есть в процессе, но серверная часть его не вызывает: клиент и синхронизация — блок 15.

Вход по логину и паролю (добавлено по решению владельца 2026-12-18, ТЗ 8.1 обновлено): `POST /api/v1/hh/connect/password` → `LoginWithPasswordHandler` → шлюз → процесс `POST /auth/login` (`connected`, `code_required` с `loginState` — дальше обычный `/connect/verify`, `invalid_credentials`, `captcha`, `error`). Пароль используется один раз, не хранится и не журналируется (`#[SensitiveParameter]`, тесты на ответы процесса и шлюз; без согласия с риском до шлюза не доходит). Общее сохранение подключения вынесено в `HhSessionConnector` (его используют вход по коду, по паролю и ручной импорт). Проверено: юнит-тесты, контрактные тесты PHP-клиента против процесса, браузерный тест в Chromium против `hh-stub` (`correct-password`, `needs-code`, неверный пароль, капча). НЕ проверено: форма входа по паролю на настоящем hh.ru (`passwordTab`, `passwordInput`, `passwordSubmitButton`, `passwordError` в `selectors.json` записаны по памяти). Хранение пароля для автоматического перевхода (как у Сизифа) не принято: это отдельное решение с шифрованием и ротацией.

### Блок 13: гейты качества
- [x] Psalm 6 (уровень 2, `psalm.xml`) подключён в `make lint`; PHPStan идёт в один процесс (лимит памяти контейнера 512 МБ).
- [ ] `composer audit` сообщает 40 уведомлений безопасности по 11 пакетам — разобрать и обновить зависимости.
- [ ] Покрытие (pcov/xdebug): домен ≥ 95%, действия ≥ 90%, обеспечение ≥ 70%, всего ≥ 80%; Trivy; сборка контейнеров в CI.
- [ ] Весь набор проверок — не дольше 5 минут (сейчас PHPStan идёт в один процесс из-за лимита памяти контейнера 512 МБ).

### Блок 14: изменения схемы
- [x] Сделано, см. ADR-008. Осталось по схеме: отметка «код-слово исправлено вручную», если понадобится сводке.

### Блок 15: недостающий API и доработки модулей
- [x] Поисковые фразы: `GET/POST/DELETE /api/v1/search-queries` (`SearchQueryController`, `AddSearchQueryHandler`: пробелы приводятся к одному, не больше 20 включённых фраз, повторное добавление безопасно по уникальному ключу). Планировщик ставит задания именно по ним.
- [x] Резюме: `GET /api/v1/resumes`, `POST /api/v1/resumes/sync` (данные входа владельца → процесс `/resumes/list` → сохранение), `PUT /api/v1/resumes/{id}` (название, текст для модели, участие в откликах); модуль Letter (`ResumeController`, `SyncResumesHandler`, `DbalResumeRepository`, `SidecarHhResumesClient`). Миграция `Version20261218000000`: частичный уникальный индекс по `(user_id, hh_resume_id)` — синхронизация идемпотентна; пустой текст с hh.ru не затирает вписанный владельцем.
- [x] Все клиенты браузерного процесса (вход, отклик, переписка, резюме) ходят через один `SidecarHttpClient` с общим предохранителем (раньше копия в каждом клиенте; заодно ловятся ошибки разбора JSON ответа).
- Ограничение: hh.ru через процесс пока отдаёт только названия резюме, текст (на странице `/resume/<хеш>`) не читается, поэтому текст нужно вписать через `PUT /resumes/{id}`, иначе письма пишутся по одному названию.
- [x] `GET /api/v1/llm/providers` (источники, платность, состояние предохранителя; сеть не трогает, в интерфейс `CircuitBreakerInterface` добавлен чтение-только `isOpen`), `POST /api/v1/llm/test-letter` (одна попытка без исправлений, замечания проверки показываются как есть, отклик не создаётся; расходует токены, в том числе платного источника), `POST /api/v1/llm/test-filter` (оценка моделью с текущим текстом правил, без простых правил, без сохранения). Проверено юнит-тестами с заглушками моделей; против настоящей Ollama и DeepSeek не запускалось.
- [ ] Запасные источники Groq и Qwen DashScope (по образцу DeepSeek, цена в `services.yaml`).
- [x] Кэш оценки моделью на сутки (TZ 8.5.6): `CachedAiVacancyFilter` + `RedisAiDecisionCache` (ключ — вакансия и хеш текста правил, срок 24 часа, сбой модели не кэшируется); работает для пробной оценки и для `app:vacancy:reevaluate`. В основном конвейере повторов одной пары и так нет (оценка хранится в базе), поэтому выигрыш — при переоценке и подборе правил.
- [ ] Ночной прогон 20 эталонов (порог 85%), пометка недоступной модели, `app:llm:benchmark`.
- [ ] Единый `/settings` по ТЗ — собрать из трёх модулей на уровне API-шлюза либо зафиксировать разделение в OpenAPI.
- [ ] Показ в сводке причин «зарплата в другой валюте не проверялась».

### Блок 16: интерфейс
- [ ] React-страницы (подключение, сводка, вакансии, отклики, настройки, письма, помощник), Zod-описания ответов, подписка на данные, граница ошибок, Vitest + Testing Library.
- [ ] Целостные сценарии Playwright против заглушки hh.ru.

### Блок 17: документация и эксплуатация
- [ ] README с запуском (сейчас 77 байт), OpenAPI для `/api/v1`, AsyncAPI и JSON Schema событий, `docs/kafka-notes.md` (10 пунктов учебного плана), runbook по приложению Г, ежемесячное учебное восстановление из копии.

## РЕВЬЮ БЛОКОВ 11–12: ЧТО ИСПРАВЛЕНО

- Планировщик не запускает консольную команду из сервиса: очистка вынесена в `ExpiredDataPurger` (сроки хранения в одном месте, результат `PurgeReport` пишется в журнал).
- Один `MessageSourceFactory` вместо двух мест, где вручную собирался `RdKafkaMessageSource`; пропущенное из-за перераспределения подтверждение пишется в журнал (раньше проглатывалось молча).
- Обработка SIGTERM вынесена в `StoppableCommand` (была скопирована в `app:consume` и `app:scheduler:run`).
- Убраны лишняя проверка пустого списка в `EnqueueSearchRequestsHandler`, мёртвая ветка разбора JSONB в `DbalActiveResumeProvider`, методы-прокладки `isDue` в задачах планировщика (теперь `schedule()`).
- Node: ответы по методам без `null` и `??` (`Outcomes` с функциями на «капча / вход устарел / ошибка»), двойник `SilentNotifier` ушёл из боевого кода, браузерный драйвер ждёт появления результата (`firstVisible`) вместо фиксированных пауз и 1,5-секундных проб, ошибка запуска браузера объясняет, что делать.
- Тесты: два класса в одном файле разнесены, `FixedOwner` принимает номер, полные имена классов заменены импортами.

## РЕВЬЮ ВСЕГО КОДА (2026-12-18, уровень сеньора)

- PHP 8.3/8.4: 183 класса стали `final readonly class` (убрано повторение `readonly` в каждом свойстве), 91 файл получил типизированные константы (`private const int ...`). PSR-4 проверен `composer dump-autoload --strict-psr` (чисто), гигиена PSR-12 (strict_types, одна сущность на файл, без табуляций и хвостовых пробелов) — скриптом; `php-cs-fixer` поставить не удалось (нет сети), стиль автоматически не форматировался.
- SRP: `SendReplyHandler` (13 зависимостей, `?SendReplyResult` как «проверок нет») разделён на `ReplySendingGate`, `SentReplyRecorder`, `ReplyRefusalRecorder` (в обработчике 8 зависимостей, null убран: `SendPostponement`); `PollMessagesHandler` (12 зависимостей) — на `MessageTypeResolver` и `IncomingMessageRecorder`; `HhPublicApiClient` (334 строки) — на клиент, `HhJsonReader` и `HhVacancyMapper`.
- Реальные дефекты: (1) пять HTTP-клиентов ловили не тот класс исключения JSON (`\JsonException` вместо `DecodingExceptionInterface`) — испорченный ответ Ollama, DeepSeek и hh.ru не превращался в «недоступно»; теперь общий `OllamaChatClient` вместо трёх копий и исправленные DeepSeek и hh.ru, с регрессионными тестами; (2) `FallbackLlmProvider` спрашивал предохранитель дважды на одно обращение, поэтому платный источник в состоянии «одна проба» не мог быть опробован; теперь вопрос ровно один раз.
- null: `FallbackLlmProvider::tryProvider` и `OllamaAiVacancyFilter::parseDecision` больше не возвращают null как сигнал (исключения). Оставлены, как предметные: поля вакансии и отклика, срок входа, момент прошлого цикла, заголовки сообщений, таймаут чтения, `NULL` из базы; `find*`-методы хранилищ (наряду с `get*`, которые бросают исключение) — «записи нет» естественно для поиска.
- Дубли: `SidecarHttpClient` вместо четырёх копий, `StoppableCommand` вместо двух, `ReadsJsonResponses` и `SendReplyHandlerFactory` в тестах; в Node — `encodeLoginState`, `connectedResult`.
- Не сделано сознательно: `ConsumerLoop` (12 параметров конструктора) и `DbalDashboardReadModel` (271 строка запросов) оставлены — первый это сборка инфраструктурных границ цикла, второй связный набор запросов одной модели чтения.

## ОТКЛОНЕНИЯ И ОГРАНИЧЕНИЯ РЕАЛИЗАЦИИ

- Настройки TZ `/settings` разделены по модулям: `/settings` (отбор), `/settings/letter` (письма), `/settings/pacing` (распределение откликов).
- Пометки «плохое письмо» пишутся в `letter_reference_samples` (ADR-008).
- Агентский `RedisHeartbeatReporter` из плана назван `RedisHeartbeatReader` (читает то, что пишет `Shared\Infrastructure\Redis\RedisHeartbeatReporter`).
- Образ php теперь с `pcntl` и `bcmath` (в `backend/Dockerfile`). Локально без сети пересобрать образ целиком нельзя: образ `resonance-php` дособран поверх прежнего, при обычной сборке с сетью результат тот же.
- Node-процесс Playwright: в образе нет браузеров и нет доступа к npm, поэтому браузерные сценарии блока 12 не проверены; проверены HTTP-контракт, схемы и PHP-клиенты (через драйвер-заглушку).
