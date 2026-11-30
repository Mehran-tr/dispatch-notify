<?php

declare(strict_types=1);

namespace App\Notification\Application\Rendering;

use App\Notification\Domain\Notification;
use App\Shared\Application\Contract\RenderedNotification;

/** The one place that turns a Notification into what devices receive. Used by fan-out and by the published renderer. */
final class NotificationRendering
{
    public static function of(Notification $notification): RenderedNotification
    {
        return new RenderedNotification(
            clientAppId: $notification->clientAppId()->toString(),
            notificationId: $notification->id()->toString(),
            payload: $notification->pushPayload(),
            ttlSeconds: $notification->ttlSeconds(),
            urgency: $notification->urgency()->value,
            topic: $notification->content()->tag(),
            expiresAt: $notification->expiresAt()->format(\DATE_ATOM),
            category: $notification->category()->value,
        );
    }
}
