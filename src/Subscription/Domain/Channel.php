<?php

declare(strict_types=1);

namespace App\Subscription\Domain;

/**
 * Delivery channels a device can subscribe through. Adding a channel means adding a case here,
 * a PushAddress implementation, and (from v0.2) a ChannelSender adapter. Nothing else changes.
 */
enum Channel: string
{
    case WebPush = 'web_push';
    case Fcm = 'fcm';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
