<?php

declare(strict_types=1);

namespace App\Subscription\Domain;

enum SubscriptionStatus: string
{
    case Active = 'active';
    /** The user or client app unsubscribed explicitly. */
    case Revoked = 'revoked';
    /** The push service reported the address dead (HTTP 404/410). Re-registering reactivates it. */
    case Expired = 'expired';
}
