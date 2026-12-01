<?php

declare(strict_types=1);

namespace App\Notification\Domain\Exception;

use App\Notification\Domain\NotificationStatus;
use App\Shared\Domain\Exception\Conflict;

final class NotificationNotCancellable extends Conflict
{
    public static function because(NotificationStatus $status): self
    {
        return new self(\sprintf('A notification that is "%s" can no longer be cancelled.', $status->value));
    }
}
