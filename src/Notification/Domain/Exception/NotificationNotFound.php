<?php

declare(strict_types=1);

namespace App\Notification\Domain\Exception;

use App\Notification\Domain\NotificationId;
use App\Shared\Domain\Exception\NotFound;

final class NotificationNotFound extends NotFound
{
    public static function withId(NotificationId|string $id): self
    {
        return new self(\sprintf('Notification "%s" was not found.', $id));
    }
}
