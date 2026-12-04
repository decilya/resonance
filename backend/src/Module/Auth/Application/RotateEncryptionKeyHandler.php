<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\HhSessionRepositoryInterface;
use App\Module\Auth\Domain\SessionCipherInterface;
use App\Module\Auth\Infrastructure\LegacyCiphersProvider;

/**
 * Перешифровывает сессии со старых ключей на новый.
 * Возвращает число перешифрованных сессий.
 */
final class RotateEncryptionKeyHandler
{
    private SessionCipherInterface $newCipher;
    private HhSessionRepositoryInterface $sessions;
    private LegacyCiphersProvider $legacyCiphers;

    public function __construct(
        SessionCipherInterface $newCipher,
        HhSessionRepositoryInterface $sessions,
        LegacyCiphersProvider $legacyCiphers
    ) {
        $this->newCipher = $newCipher;
        $this->sessions = $sessions;
        $this->legacyCiphers = $legacyCiphers;
    }

    public function handle(): int
    {
        $rotated = 0;
        $oldCiphers = $this->legacyCiphers->all();

        foreach ($this->sessions->findAll() as $session) {
            $old = $oldCiphers[$session->blob->keyVersion] ?? null;
            if ($old === null) {
                continue;
            }
            $plain = $old->decrypt($session->blob);
            $this->sessions->save($session->withBlob($this->newCipher->encrypt($plain)));
            $rotated++;
        }

        return $rotated;
    }
}
