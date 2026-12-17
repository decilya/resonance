<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

use Symfony\Component\Uid\Uuid;

/**
 * Сообщение, прочитанное из Kafka: адрес в журнале (топик, раздел, смещение), ключ, тело и заголовки.
 *
 * Служебные заголовки повторов (TZ 5.4): attempt — номер попытки, not-before — не обрабатывать раньше этого
 * момента (unix-секунды), source-topic — топик, из которого сообщение ушло на повтор, correlation-id — сквозной номер.
 */
final class InboundMessage
{
    /** Заголовок: номер попытки обработки. */
    public const HEADER_ATTEMPT = 'attempt';

    /** Заголовок: момент, раньше которого сообщение обрабатывать нельзя (unix-секунды). */
    public const HEADER_NOT_BEFORE = 'not-before';

    /** Заголовок: исходный топик сообщения, ушедшего на повтор. */
    public const HEADER_SOURCE_TOPIC = 'source-topic';

    /** Заголовок: сквозной номер цепочки. */
    public const HEADER_CORRELATION_ID = 'correlation-id';

    /**
     * @param string $topic Топик, из которого прочитано сообщение
     * @param int $partition Раздел
     * @param int $offset Смещение в разделе
     * @param string $key Ключ сообщения
     * @param string $body Тело сообщения (JSON)
     * @param array<string, string> $headers Заголовки сообщения
     */
    public function __construct(
        public readonly string $topic,
        public readonly int $partition,
        public readonly int $offset,
        public readonly string $key,
        public readonly string $body,
        public readonly array $headers = [],
    ) {
    }

    /**
     * Номер попытки обработки: первая — 1.
     *
     * @return int Номер попытки
     */
    public function attempt(): int
    {
        $attempt = $this->headers[self::HEADER_ATTEMPT] ?? '1';

        return ctype_digit($attempt) && (int) $attempt >= 1 ? (int) $attempt : 1;
    }

    /**
     * Топик, по которому выбирается обработчик: у сообщения из топика повторов это исходный топик.
     *
     * @return string Исходный топик
     */
    public function sourceTopic(): string
    {
        return $this->headers[self::HEADER_SOURCE_TOPIC] ?? $this->topic;
    }

    /**
     * Момент, раньше которого сообщение обрабатывать нельзя.
     *
     * @return int|null Unix-секунды; null — ограничения нет (обычное сообщение)
     */
    public function notBefore(): ?int
    {
        $notBefore = $this->headers[self::HEADER_NOT_BEFORE] ?? null;

        return $notBefore !== null && ctype_digit($notBefore) ? (int) $notBefore : null;
    }

    /**
     * Сквозной номер цепочки из заголовка.
     *
     * @return string|null UUID; null, если заголовка нет или он не UUID (цепочка начнётся заново)
     */
    public function correlationId(): ?string
    {
        $correlationId = $this->headers[self::HEADER_CORRELATION_ID] ?? null;

        return $correlationId !== null && Uuid::isValid($correlationId) ? $correlationId : null;
    }

    /**
     * Разбирает тело как JSON-объект.
     *
     * @return array<string, mixed> Поля сообщения
     * @throws MalformedMessageException Если тело не JSON-объект
     */
    public function decodeBody(): array
    {
        try {
            $bodyFields = json_decode($this->body, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new MalformedMessageException(sprintf('Тело сообщения %s[%d]@%d не JSON', $this->topic, $this->partition, $this->offset));
        }
        if (!is_array($bodyFields) || array_is_list($bodyFields)) {
            throw new MalformedMessageException(sprintf('Тело сообщения %s[%d]@%d не JSON-объект', $this->topic, $this->partition, $this->offset));
        }

        /** @var array<string, mixed> $bodyFields Непустой список исключён проверкой выше, ключи объекта JSON — строки */
        return $bodyFields;
    }

    /**
     * Читает обязательное строковое поле тела.
     *
     * @param string $field Имя поля
     * @return string Значение
     * @throws MalformedMessageException Если тело не объект или поля нет
     */
    public function requireString(string $field): string
    {
        $value = $this->decodeBody()[$field] ?? null;
        if (!is_string($value) || $value === '') {
            throw new MalformedMessageException(sprintf('В сообщении нет обязательного поля %s', $field));
        }

        return $value;
    }

    /**
     * Читает обязательное булево поле тела.
     *
     * @param string $field Имя поля
     * @return bool Значение
     * @throws MalformedMessageException Если тело не объект, поля нет или оно не булево
     */
    public function requireBool(string $field): bool
    {
        $value = $this->decodeBody()[$field] ?? null;
        if (!is_bool($value)) {
            throw new MalformedMessageException(sprintf('В сообщении нет обязательного булева поля %s', $field));
        }

        return $value;
    }
}
