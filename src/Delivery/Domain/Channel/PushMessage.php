<?php

declare(strict_types=1);

namespace App\Delivery\Domain\Channel;

/** Everything a channel needs to send one message to one device. */
final readonly class PushMessage
{
    /** @param array<string, string>|null $credentials */
    public function __construct(
        public string $channel,
        public string $address,
        public ?array $credentials,
        public string $payload,
        public int $ttlSeconds,
        public string $urgency,
        public ?string $topic,
        /** Tenant: selects per-app provider credentials (e.g. VAPID keys) */
        public string $clientAppId,
    ) {
    }
}
