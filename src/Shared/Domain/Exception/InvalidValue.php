<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

/** A value object or entity was given input that breaks its invariants. Maps to HTTP 422. */
final class InvalidValue extends DomainException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
