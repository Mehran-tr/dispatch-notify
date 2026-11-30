<?php

declare(strict_types=1);

namespace App\Notification\Application\SendNotification;

final readonly class AcceptedNotification
{
    public function __construct(
        public string $notificationId,
        /** true when an earlier request with the same Idempotency-Key is being answered again */
        public bool $replayed,
    ) {
    }
}
