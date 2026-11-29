<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/**
 * The client app's own identifier for its end user. We never own users; we only reference
 * them, so the format is deliberately permissive (UUIDs, numeric IDs, "user:42", emails...).
 */
final readonly class UserId implements \Stringable
{
    public const int MAX_LENGTH = 191;
    private const string PATTERN = '/^[A-Za-z0-9._:@\-]+$/';

    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if ('' === $value || \strlen($value) > self::MAX_LENGTH) {
            throw InvalidValue::because(\sprintf('User ID must be 1-%d characters long.', self::MAX_LENGTH));
        }

        if (1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidValue::because('User ID may only contain letters, digits and . _ : @ -');
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
