<?php

declare(strict_types=1);

namespace App\Notification\Application\CancelNotification;

final readonly class CancelNotification
{
    public function __construct(
        public string $clientAppId,
        public string $notificationId,
    ) {
    }
}
