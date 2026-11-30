<?php

declare(strict_types=1);

namespace App\Notification\Domain;

/**
 * Which delivery lane a notification travels in. Transactional traffic (OTP codes, "driver is
 * arriving") must never queue behind a 1.5M-device campaign, so the lanes are separate queues
 * and workers drain the transactional one first.
 */
enum Category: string
{
    case Transactional = 'transactional';
    case Bulk = 'bulk';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
