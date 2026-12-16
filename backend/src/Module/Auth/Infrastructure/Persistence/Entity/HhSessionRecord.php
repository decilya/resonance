<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure\Persistence\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Doctrine-запись сессии hh.ru (таблица hh_sessions).
 *
 * Только отображение на БД: домен работает с HhSession и об этой записи не знает.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hh_sessions')]
final class HhSessionRecord
{
    /** Идентификатор сессии (UUID строкой). */
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    public string $id = '';

    /** Идентификатор владельца. */
    #[ORM\Column(name: 'user_id', type: 'string', length: 36)]
    public string $userId = '';

    /** Зашифрованные данные браузера. */
    #[ORM\Column(name: 'encrypted_cookies', type: 'binary')]
    public string $encryptedCookies = '';

    /** Nonce шифрования (24 байта). */
    #[ORM\Column(type: 'binary')]
    public string $nonce = '';

    /** Версия ключа шифрования. */
    #[ORM\Column(name: 'key_version', type: 'smallint')]
    public int $keyVersion = 1;

    /** Тип контакта: phone или email. */
    #[ORM\Column(name: 'contact_type', type: 'string', length: 10)]
    public string $contactType = '';

    /** Значение контакта. */
    #[ORM\Column(name: 'contact_value', type: 'string', length: 255)]
    public string $contactValue = '';

    /** Когда сессия истекает (null — неизвестно). */
    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $expiresAt = null;

    /** Когда сессия использовалась последний раз. */
    #[ORM\Column(name: 'last_used_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $lastUsedAt;

    /**
     * Создаёт пустую запись; время последнего использования — момент создания.
     */
    public function __construct()
    {
        $this->lastUsedAt = new \DateTimeImmutable();
    }
}
