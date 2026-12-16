<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Источник шифраторов для прежних версий ключа.
 *
 * Нужен ротации: чтобы расшифровать сессию, записанную старым ключом,
 * обработчику требуется шифратор именно той версии. Application зависит от
 * этого интерфейса, а не от способа хранения старых ключей.
 */
interface LegacyCiphersProviderInterface
{
    /**
     * Возвращает шифраторы прежних версий ключа.
     *
     * @return array<int, SessionCipherInterface> Шифраторы, индексированные номером версии ключа
     */
    public function all(): array;
}
