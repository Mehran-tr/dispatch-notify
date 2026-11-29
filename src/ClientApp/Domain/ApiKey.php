<?php

declare(strict_types=1);

namespace App\ClientApp\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/**
 * Secret credential of a client app. Only its SHA-256 hash is ever stored; the plain key is
 * shown once at creation. A high-entropy random key makes a fast hash appropriate here
 * (unlike passwords, there is nothing to brute-force), and it keeps lookups O(1) by index.
 */
final readonly class ApiKey
{
    private const string PREFIX = 'dn_';
    private const int RANDOM_BYTES = 32;

    private function __construct(#[\SensitiveParameter] private string $value)
    {
    }

    public static function generate(): self
    {
        return new self(self::PREFIX.bin2hex(random_bytes(self::RANDOM_BYTES)));
    }

    public static function fromString(#[\SensitiveParameter] string $value): self
    {
        if (!str_starts_with($value, self::PREFIX) || \strlen($value) !== \strlen(self::PREFIX) + self::RANDOM_BYTES * 2) {
            throw InvalidValue::because('Malformed API key.');
        }

        return new self($value);
    }

    public function hash(): string
    {
        return hash('sha256', $this->value);
    }

    /** Only for displaying the key to the operator once, right after creation. */
    public function reveal(): string
    {
        return $this->value;
    }
}
