<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

/**
 * Published contract of the Notification module. Lets the Delivery module rebuild a delivery
 * message it no longer has in hand (e.g. when recovering an attempt whose worker died).
 */
interface NotificationRenderer
{
    public function render(string $notificationId): ?RenderedNotification;
}
