<?php

declare(strict_types=1);

namespace App\ClientApp\Domain\Exception;

use App\Shared\Domain\Exception\NotFound;

final class ClientAppNotFound extends NotFound
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('Client app "%s" was not found.', $id));
    }
}
