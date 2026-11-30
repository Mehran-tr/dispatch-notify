<?php

declare(strict_types=1);

namespace App\Notification\Domain;

enum NotificationStatus: string
{
    /** Stored; fan-out to devices is queued. */
    case Accepted = 'accepted';
    /** One delivery per active device has been queued. Per-device outcomes live in the Delivery module. */
    case Dispatched = 'dispatched';
}
