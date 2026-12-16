<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Сессия hh.ru: чья она, чем зашифрована и какой контакт использован для входа.
 *
 * Неизменяемая: смена шифртекста при ротации ключа даёт новый объект (withBlob).
 */
final class HhSession
{
    /**
     * Значение контакта у сессии, подключённой ручной вставкой данных браузера. Колонка контакта обязательна,
     * а контакта при импорте нет, поэтому ставится явная пометка. Тип контакта у такой сессии условный
     * (CHECK базы допускает только phone и email); способ подключения определяется методом connectionMethod().
     */
    public const IMPORTED_CONTACT_MARK = 'manual-import';

    /**
     * @param string $id Идентификатор сессии (UUID)
     * @param string $userId Идентификатор владельца (UUID)
     * @param EncryptedSessionBlob $blob Зашифрованные cookies сессии
     * @param string $contactType Тип контакта входа: phone или email
     * @param string $contactValue Значение контакта входа
     * @param \DateTimeImmutable|null $expiresAt Когда сессия истекает; null — срок неизвестен
     */
    public function __construct(
        public readonly string $id,
        public readonly string $userId,
        public readonly EncryptedSessionBlob $blob,
        public readonly string $contactType,
        public readonly string $contactValue,
        public readonly ?\DateTimeImmutable $expiresAt = null,
    ) {
    }

    /**
     * Возвращает копию сессии с новым зашифрованным блобом (при ротации ключа).
     *
     * @param EncryptedSessionBlob $reencryptedBlob Блоб, зашифрованный актуальным ключом
     * @return self Новая сессия с теми же идентификаторами и контактом
     */
    public function withBlob(EncryptedSessionBlob $reencryptedBlob): self
    {
        return new self($this->id, $this->userId, $reencryptedBlob, $this->contactType, $this->contactValue, $this->expiresAt);
    }

    /**
     * Способ, которым подключена сессия: по коду или ручной вставкой.
     *
     * @return ConnectionMethod Способ подключения
     */
    public function connectionMethod(): ConnectionMethod
    {
        return $this->contactValue === self::IMPORTED_CONTACT_MARK ? ConnectionMethod::Import : ConnectionMethod::Code;
    }
}
