<?php

declare(strict_types=1);

namespace App\ClientApp\Application\Port;

/** Encryption at rest for secrets the service must be able to read back (not for API keys: those are hashed). */
interface SecretCipher
{
    public function encrypt(#[\SensitiveParameter] string $plaintext): string;

    public function decrypt(string $ciphertext): string;
}
