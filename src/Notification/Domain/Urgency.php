<?php

declare(strict_types=1);

namespace App\Notification\Domain;

/**
 * RFC 8030 §5.3 Urgency. Lets the push service (and the device's battery saver) decide how
 * aggressively to deliver: "high" wakes the device, "low" can wait for the next wake-up.
 */
enum Urgency: string
{
    case VeryLow = 'very-low';
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $u): string => $u->value, self::cases());
    }
}
