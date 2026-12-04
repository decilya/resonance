<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Сессия hh.ru: кому принадлежит, чем зашифрована, как связаться.
 */
final class HhSession
{
    public readonly string $id;
    public readonly string $userId;
    public readonly EncryptedSessionBlob $blob;
    public readonly string $contactType;
    public readonly string $contactValue;

    public function __construct(
        string $id,
        string $userId,
        EncryptedSessionBlob $blob,
        string $contactType,
        string $contactValue
    ) {
        $this->id = $id;
        $this->userId = $userId;
        $this->blob = $blob;
        $this->contactType = $contactType;
        $this->contactValue = $contactValue;
    }

    /**
     * Восстанавливает сессию из хранилища.
     */
    public static function restore(
        string $id,
        string $userId,
        EncryptedSessionBlob $blob,
        string $contactType,
        string $contactValue
    ): self {
        return new self($id, $userId, $blob, $contactType, $contactValue);
    }

    /**
     * Возвращает копию с новым зашифрованным блобом (для ротации ключа).
     */
    public function withBlob(EncryptedSessionBlob $newBlob): self
    {
        return new self($this->id, $this->userId, $newBlob, $this->contactType, $this->contactValue);
    }
}
