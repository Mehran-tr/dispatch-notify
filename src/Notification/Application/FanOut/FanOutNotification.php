<?php

declare(strict_types=1);

namespace App\Notification\Application\FanOut;

/** Internal job of the Notification module, stored in the transactional outbox. */
final readonly class FanOutNotification
{
    public function __construct(public string $notificationId)
    {
    }
}
