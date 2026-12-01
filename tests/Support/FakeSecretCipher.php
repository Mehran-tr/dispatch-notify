<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\ClientApp\Application\Port\SecretCipher;

/** Reversible and obviously-not-plaintext, so tests can assert nothing is stored in clear. */
final class FakeSecretCipher implements SecretCipher
{
    public function encrypt(string $plaintext): string
    {
        return 'enc:'.base64_encode($plaintext);
    }

    public function decrypt(string $ciphertext): string
    {
        return (string) base64_decode(substr($ciphertext, 4), true);
    }
}
