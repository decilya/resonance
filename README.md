# Резонанс

AI-агент автооткликов на hh.ru: ищет вакансии по вашим фразам, отбирает их простыми правилами и локальной моделью, пишет сопроводительные письма, отправляет отклики с соблюдением суточного предела и пауз, следит за перепиской и присылает уведомления в Telegram. Полное описание — в [ТЗ](TZ.md); состояние работ и оставшееся — в [плане](docs/claude-work-plan.md).

> **Статус:** серверная часть и браузерный процесс написаны и проверены тестами на заглушках; интерфейс написан и покрыт тестами, но в живом браузере против настоящего API не проверялся; работа против настоящего hh.ru проверена частично (см. раздел «Что проверено» в плане). Запускать на боевом аккаунте можно только после пунктов раздела «До запуска» плана.

## Как устроено

```
 ┌────────────┐   события (outbox → Kafka)   ┌─────────────────────────────────────────────┐
 │ планировщик│ ───────────────────────────▶ │ получатели: поиск → отбор → письма → отправка│
 └────────────┘                               └───────────────┬─────────────────────────────┘
        │ опрос переписки                                     │ HTTP
        ▼                                                     ▼
 ┌─────────────┐   HTTP    ┌───────────────────────────────────────────┐
 │ API (Symfony)│ ───────▶ │ браузерный процесс (Node + Playwright)    │ ──▶ hh.ru
 └─────────────┘           └───────────────────────────────────────────┘
        │
   PostgreSQL · Redis · Kafka (KRaft) · Ollama (локальная модель)
```

- **backend/** — Symfony 7.4, PHP 8.4, модули `Auth`, `Vacancy`, `Filter`, `Letter`, `Reply`, `Message`, `Dashboard`, `Agent` (слои Domain / Application / Infrastructure / UI). Межмодульное общение — через Kafka и публичные интерфейсы, события — через outbox.
- **playwright-sidecar/** — вспомогательный процесс: вход в hh.ru (по коду или по логину и паролю), отправка отклика, чтение переписки (JSON-методы чата), список резюме. Не хранит состояния: данные входа приходят в каждом запросе.
- **hh-stub/** — заглушка hh.ru (страницы входа, вакансии, резюме и JSON чата) для проверок без настоящего сайта.
- **frontend/** — интерфейс (React 19, Vite, TanStack Query, Zustand, Zod): сводка, вакансии, отклики, настройки, подключение hh.ru, помощник. При первом открытии просит токен `API_BEARER_TOKEN`; dev-сервер на `http://localhost:5173`.
- **docs/** — правила кода, ADR, схемы обмена с браузерным процессом, заметки по Kafka, план.

## Что нужно

Docker с Compose, `make`. Для локальной модели — до 8 ГБ памяти под Ollama и скачанные модели (`make models`). Доступ в интернет нужен при сборке образов, установке Chromium и для работы с hh.ru.

## Первый запуск

```bash
cp .env.example .env
make cluster-id   # скопировать вывод в KAFKA_CLUSTER_ID
make key          # скопировать вывод в HH_ENCRYPTION_KEY (ключ шифрования данных входа)
# заполнить DB_PASSWORD, API_BEARER_TOKEN, FRONTEND_ORIGIN; при необходимости TELEGRAM_*, DEEPSEEK_API_KEY
make up           # собрать и поднять все сервисы, включая получателей, планировщик и отправитель событий
make migrate      # применить миграции базы
make models       # скачать модели Ollama (долго, гигабайты)
make health       # проверить, что сервисы отвечают
```

Топики Kafka создаёт сервис `kafka-init` при старте. Браузеры Playwright докачиваются в именованный том при старте сервиса `playwright` (`make sidecar-browsers` — вручную).

Адреса: API `http://localhost:8080/api/v1`, веб-интерфейс Kafka `http://localhost:8090`, браузерный процесс `http://localhost:3001` (все методы — POST, `/health` — GET).

## Работа через API

Все методы — под `/api/v1`, заголовок `Authorization: Bearer <API_BEARER_TOKEN>`; ошибки в форме `{error: {code, message}}`. Основное:

| Что | Методы |
|---|---|
| Подключение hh.ru | `POST /hh/connect/start` и `/verify` (по коду), `POST /hh/connect/password` (по паролю), `POST /hh/connect/import` (вставка данных браузера), `POST /hh/disconnect`, `GET /hh/status` |
| Поисковые фразы | `GET/POST /search-queries`, `DELETE /search-queries/{id}` |
| Резюме | `GET /resumes`, `POST /resumes/sync`, `PUT /resumes/{id}` (название, текст для модели, участие в откликах) |
| Настройки | `GET/PUT /settings` (отбор), `/settings/letter`, `/settings/pacing` |
| Вакансии и отклики | `GET /vacancies`, `GET /vacancies/{id}`, `PUT /vacancies/{id}/code-word`, `GET /replies`, `GET /replies/{id}/messages`, `POST /replies/{id}/retry`, `POST /replies/{id}/mark-bad-letter` |
| Помощник | `POST /agent/start`, `POST /agent/stop`, `GET /agent/status`, `GET /dashboard/*` |
| Модели | `GET /llm/providers`, `POST /llm/test-letter`, `POST /llm/test-filter` |

Порядок подключения: подключить hh.ru → `POST /resumes/sync`, вписать текст резюме через `PUT /resumes/{id}` (hh.ru пока отдаёт только названия) → добавить поисковые фразы → настроить отбор и письма → `POST /agent/start`.

## Команды вмешательства

```bash
docker compose exec php php bin/console app:reply:retry {replyId}        # повторить отклик в состоянии «ошибка» или «предел»
docker compose exec php php bin/console app:dlq:replay dlq.reply.send    # переиграть очередь необработанных (или dlq.letter.generate)
docker compose exec php php bin/console app:vacancy:reevaluate {vacancyId}
docker compose exec php php bin/console app:outbox:requeue-parked        # вернуть припаркованные исходящие события
docker compose exec php php bin/console app:hh:rotate-encryption-key     # перешифровать данные входа новым ключом
docker compose exec php php bin/console app:maintenance:purge            # очистка (планировщик делает это сам в 04:00 по Москве)
```

Порядок разбора очереди необработанных — в [заметках по Kafka](docs/kafka-notes.md), пункт 6.

## Проверки

```bash
make test           # юнит-тесты (быстро)
make test-all       # все тесты: нужны PostgreSQL, Redis, Kafka; контрактные тесты браузерного процесса — при запущенном `make sidecar-stub`
make lint           # PHPStan (максимальный уровень) и Psalm
make frontend-test  # типы и тесты интерфейса (Vitest)
make sidecar-test   # тесты браузерного процесса (Node)
make sidecar-e2e    # сквозной тест браузерного процесса в Chromium против заглушки hh-stub
```

## Правила разработки

Код пишется по [правилам](docs/claude-system-prompt.md) и [стандартам Symfony](docs/symfony-coding-standards.md): TDD, `final readonly` классы, явные статусы вместо `null`, один обработчик — одно действие, ревью перед каждым коммитом. Решения по архитектуре — в [docs/adr](docs/adr).

## Ответственность

Соглашение hh.ru запрещает массовые отклики; риск блокировки аккаунта лежит на владельце, и при первом подключении программа требует явного согласия с этим (ТЗ, раздел 13).
