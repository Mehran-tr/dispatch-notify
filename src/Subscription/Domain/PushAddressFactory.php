<?php

declare(strict_types=1);

namespace App\Subscription\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/** Builds the right PushAddress for a channel from raw input. The only place that switches on Channel. */
final class PushAddressFactory
{
    /** @param array<string, mixed> $keys */
    public static function create(string $channel, string $address, array $keys = []): PushAddress
    {
        return match (Channel::tryFrom($channel)) {
            Channel::WebPush => WebPushAddress::from($address, self::stringOrNull($keys, 'p256dh'), self::stringOrNull($keys, 'auth')),
            Channel::Fcm => FcmAddress::from($address),
            null => throw InvalidValue::because(\sprintf('Unknown channel "%s". Supported: %s.', $channel, implode(', ', Channel::values()))),
        };
    }

    /** @param array<string, mixed> $keys */
    private static function stringOrNull(array $keys, string $name): ?string
    {
        $value = $keys[$name] ?? null;

        return \is_string($value) ? $value : null;
    }
}
