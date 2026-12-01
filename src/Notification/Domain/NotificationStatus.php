<?php

declare(strict_types=1);

namespace App\Notification\Domain;

/**
 *   accepted ───────────────┐
 *   scheduled (sendAt) ─────┼──► dispatched
 *   deferred (quiet hours) ─┘     (one delivery per device queued)
 *        │
 *        ├──► suppressed (muted, frequency cap, would expire)
 *        └──► cancelled  (client app withdrew it).
 */
enum NotificationStatus: string
{
    /** Stored; fan-out to devices is queued. */
    case Accepted = 'accepted';
    /** Waiting for its sendAt time. */
    case Scheduled = 'scheduled';
    /** Postponed until the recipient's quiet hours end. */
    case Deferred = 'deferred';
    /** One delivery per active device has been queued. Per-device outcomes live in the Delivery module. */
    case Dispatched = 'dispatched';
    /** Deliberately not sent; see suppressionReason. */
    case Suppressed = 'suppressed';
    case Cancelled = 'cancelled';

    public function isAwaitingFanOut(): bool
    {
        return \in_array($this, [self::Accepted, self::Scheduled, self::Deferred], true);
    }
}
