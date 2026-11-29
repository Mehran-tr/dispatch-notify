<?php

declare(strict_types=1);

namespace App\Notification\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/** Client-chosen key that makes POST /v1/notifications safe to retry (IETF draft "Idempotency-Key" header). */
final readonly class IdempotencyKey
{
    public const int MAX_LENGTH = 255;

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,'.self::MAX_LENGTH.'}$/', $value)) {
            throw InvalidValue::because(\sprintf('Idempotency-Key must be 1-%d printable ASCII characters without spaces.', self::MAX_LENGTH));
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
