# Стандарты кода Symfony для проекта Резонанс

## Адаптация правил Yii2 → Symfony

| Yii2 | Symfony | Обоснование |
|------|---------|-------------|
| Yii::$app->get() | Конструктор + DI | Symfony DI контейнер, автосвязывание |
| ActiveRecord | Doctrine Entity + Repository | ORM с маппингом |
| Form-модели (yii\base\Model) | DTO + Symfony Validator атрибуты | Декларативная валидация |
| save(false) | $em->flush() без событий | Запрет подавления событий |
| Yii::$app->db->beginTransaction() | $em->getConnection()->beginTransaction() | Ручное управление транзакциями |
| Yii::$container->get() | Конструктор + автосвязывание | DI через конструктор |
| FormRequest (Laravel) | #[MapRequestPayload] + Assert | Symfony 7+ валидация |
| Query Builder | DQL/QueryBuilder в Repository | Только в Infrastructure слое |
| saveQuietly() | $em->flush() без событий | Запрет |

## ЗАПРЕЩЕНО

1. **app(), resolve(), container->get()** в бизнес-коде — только в DomainBootstrap (composition root)
2. **Сырые SQL** вне Infrastructure слоя — только DQL/QueryBuilder в Repository
3. **lockForUpdate** — использовать уникальные ключи + ON CONFLICT DO NOTHING
4. **save(false)** — запрет подавления событий Doctrine
5. **Union-типы** в возвращаемых значениях — один конкретный DTO
6. **null вместо статуса** — явный статус или булев флаг
7. **Методы-прокладки** — метод из одной строки вызова другого метода
8. **Пустые заглушки** — $x = ''; if (...) { $x = ...; } — писать прямое присвоение
9. **Лишние переменные** — передавать значение напрямую
10. **try/catch с getMessage()** — пусть исключение долетает до ErrorHandler
11. **Count-проверки** для идемпотентности — только уникальные ключи БД
12. **Float/int для денег** (Phase 2) — только строки + bcmath с именованными аргументами
13. **Подстановка '0' вместо null** — если цена не задана, это null, никогда '0'

## РАЗРЕШЕНО

1. **Property promotion** — современный синтаксис PHP 8+
2. **Конструктор + автосвязывание** — стандартный DI Symfony
3. **Doctrine Entity + Repository** — стандартный паттерн
4. **Symfony Validator атрибуты** — декларативная валидация DTO
5. **Ручные транзакции** — beginTransaction/commit/rollBack
6. **Outbox pattern** — события после транзакции
7. **Уникальные ключи** — идемпотентность на уровне БД
8. **Value Objects** — неизменяемые объекты для фиксированных структур
9. **DTO** — передача данных между слоями

## PHPDoc СТАНДАРТ

```php
/**
 * Шифрует данные сессии hh.ru алгоритмом XSalsa20-Poly1305.
 *
 * @param string $plaintext Исходные данные (cookies + метаданные)
 * @return EncryptedSessionBlob Зашифрованный blob с nonce и версией ключа
 * @throws InvalidArgumentException Если ключ некорректен
 */
public function encrypt(string $plaintext): EncryptedSessionBlob
```

- Русские описания
- @param с типом и описанием
- @return с типом и описанием
- @throws для исключений
- ?string вместо string|null

## НЕЙМИНГ

**Запрещено:**
- $data, $result, $temp, $item, $remaining, $decoded, $raw
- make(), process(), handle() без конкретики
- Abstract-имена без бизнес-смысла

**Разрешено:**
- $session, $parsedSettings, $fileContents, $difference, $providerResponse
- encrypt(), decrypt(), rotate(), filter(), evaluate()
- Конкретные бизнес-имена

## TDD ПРОТОКОЛ

1. Написать падающий тест (красная фаза)
2. Минимальная реализация (зелёная фаза)
3. Рефакторинг под SOLID (рефакторинг фаза)
4. Интеграционный тест
5. MR с passing tests

**Запрещено:**
- Писать код без теста
- Коммитить без phpstan/psalm/phpunit
- Создавать DTO ради двух полей
- Править код вне задачи

## АРХИТЕКТУРА МОДУЛЯ

```
Module/
  Domain/          # Entity, ValueObject, Enum, RepositoryInterface
  Application/     # Command, Query, Handler, DTO
  Infrastructure/  # DoctrineRepository, ExternalClient, Adapter
  UI/              # Controller, Request, Response
```

**Правила:**
- Domain не знает о Doctrine, HTTP, Kafka, LLM
- Application оркестрирует Domain и Repository-интерфейсы
- Infrastructure реализует интерфейсы из Domain/Application
- UI тонкий: валидация → маппинг → Handler → Response

## АВТОНОМНОСТЬ РАЗРАБОТЧИКА

Claude принимает решения сам, оптимально. Не спрашивает по мелочам.

**Спрашивать только при:**
- Ошибка в ТЗ (противоречие)
- Изменение архитектуры (новый модуль, схема БД, Kafka-топология)
- Невозможность продолжить (нет доступа к сервису, тест не проходит после 5 попыток)

**Не спрашивать:**
- Стиль, нейминг, паттерны, порядок файлов, разбиение классов

## КОД — ИСТОЧНИК ИСТИНЫ

Код объясняет себя именами, типами и структурой. Нужен комментарий, чтобы понять «что делает» — значит, нужно переименовать, выделить метод или ввести тип. Комментарии и PHPDoc отвечают на «почему» и фиксируют контракт, а не пересказывают тело метода. Состояние выражается типом (enum, значение-объект, исключение), а не строкой, флагом или `null`.

## КОД-РЕВЬЮ СЕНЬОРА

После каждого пункта задачи и перед любым коммитом свой дифф читается как чужой. Проверяются: ИИ-слоп (пересказ кода в комментариях, правдоподобный, но непроверенный код), оверинжиниринг (абстракции без второго потребителя), методы-прокладки (метод только передаёт вызов дальше), нечитаемый код (длинные методы, вложенность, `new` внутри метода), лишние `if` и `null` (явный статус, пустая коллекция или исключение вместо `null`), дубли, соответствие современным практикам Symfony (внедрение через конструктор, теги и `_instanceof`, `#[AsCommand]`, `readonly`, enum, параметры контейнера, Validator-атрибуты) и качество тестов (падают при поломке защищаемого свойства). Полный порядок — в `docs/claude-system-prompt.md`, раздел «Код-ревью сеньора».
