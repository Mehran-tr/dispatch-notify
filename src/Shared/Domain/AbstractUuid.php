<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\InvalidValue;
use Symfony\Component\Uid\Uuid;

/**
 * Typed identifier backed by a UUID. Subclasses exist so a SubscriptionId can never be
 * passed where a ClientAppId is expected.
 *
 * UUIDv7 is time-ordered, which keeps B-tree index inserts append-mostly at high write rates.
 */
abstract class AbstractUuid implements \Stringable
{
    final protected function __construct(private readonly string $value)
    {
    }

    public static function generate(): static
    {
        return new static(Uuid::v7()->toRfc4122());
    }

    public static function fromString(string $value): static
    {
        if (!Uuid::isValid($value)) {
            throw InvalidValue::because(\sprintf('"%s" is not a valid identifier.', $value));
        }

        return new static(strtolower($value));
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $other instanceof static && $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
