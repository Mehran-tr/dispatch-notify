<?php

declare(strict_types=1);

namespace App\Notification\Application\GetNotification;

final readonly class GetNotification
{
    public function __construct(
        public string $clientAppId,
        public string $notificationId,
    ) {
    }
}
