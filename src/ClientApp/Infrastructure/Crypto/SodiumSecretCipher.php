<?php

declare(strict_types=1);

namespace App\ClientApp\Infrastructure\Crypto;

use App\ClientApp\Application\Port\SecretCipher;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * libsodium secretbox (XSalsa20-Poly1305): authenticated encryption, random nonce per value.
 * Format: "v1:" . base64(nonce . ciphertext), so the key or algorithm can be rotated later.
 *
 * The key comes from APP_ENCRYPTION_KEY (base64, 32 bytes): `make encryption-key`.
 */
final readonly class SodiumSecretCipher implements SecretCipher
{
    private const string PREFIX = 'v1:';

    public function __construct(
        #[Autowire(env: 'APP_ENCRYPTION_KEY')]
        #[\SensitiveParameter]
        private string $base64Key,
    ) {
    }

    public function encrypt(#[\SensitiveParameter] string $plaintext): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX.base64_encode($nonce.sodium_crypto_secretbox($plaintext, $nonce, $this->key()));
    }

    public function decrypt(string $ciphertext): string
    {
        if (!str_starts_with($ciphertext, self::PREFIX)) {
            throw new \RuntimeException('Unsupported ciphertext format.');
        }

        $raw = base64_decode(substr($ciphertext, \strlen(self::PREFIX)), true);
        if (false === $raw || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Malformed ciphertext.');
        }

        $plaintext = sodium_crypto_secretbox_open(
            substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key(),
        );
        if (false === $plaintext) {
            throw new \RuntimeException('Ciphertext could not be decrypted (wrong APP_ENCRYPTION_KEY?).');
        }

        return $plaintext;
    }

    private function key(): string
    {
        $key = base64_decode($this->base64Key, true);
        if (false === $key || \SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== \strlen($key)) {
            throw new \LogicException('APP_ENCRYPTION_KEY must be 32 bytes, base64-encoded (make encryption-key).');
        }

        return $key;
    }
}
