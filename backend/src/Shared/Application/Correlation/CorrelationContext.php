<?php

declare(strict_types=1);

namespace App\Shared\Application\Correlation;

use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

/**
 * Хранит сквозной номер цепочки для текущей обработки.
 *
 * Номер приходит в заголовке Kafka-сообщения (adopt) либо создаётся на входе
 * в цепочку (startNew), и дальше попадает в каждую строку журнала и в заголовки
 * исходящих сообщений. Так путь одного отклика собирается из всех шагов.
 */
final class CorrelationContext
{
    private ?string $correlationId = null;

    /**
     * Возвращает номер текущей цепочки; если его ещё нет — создаёт новый.
     *
     * @return string UUID цепочки
     */
    public function current(): string
    {
        return $this->correlationId ??= Uuid::v7()->toRfc4122();
    }

    /**
     * Принимает номер из входящего сообщения, продолжая его цепочку.
     *
     * @param string $correlationId UUID из заголовка сообщения
     * @return void
     * @throws InvalidArgumentException Если строка не UUID
     */
    public function adopt(string $correlationId): void
    {
        if (!Uuid::isValid($correlationId)) {
            throw new InvalidArgumentException('Сквозной номер цепочки должен быть UUID');
        }
        $this->correlationId = $correlationId;
    }

    /**
     * Начинает новую цепочку (например, при постановке задания планировщиком).
     *
     * @return string UUID новой цепочки
     */
    public function startNew(): string
    {
        $this->correlationId = Uuid::v7()->toRfc4122();

        return $this->correlationId;
    }
}
