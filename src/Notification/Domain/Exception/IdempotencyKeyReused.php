<?php

declare(strict_types=1);

namespace App\Notification\Domain\Exception;

use App\Shared\Domain\Exception\DomainException;

/** Maps to 422, as recommended by the IETF Idempotency-Key draft for a key reused with another payload. */
final class IdempotencyKeyReused extends DomainException
{
    public static function withDifferentPayload(): self
    {
        return new self('This Idempotency-Key was already used with a different request body.');
    }
}
