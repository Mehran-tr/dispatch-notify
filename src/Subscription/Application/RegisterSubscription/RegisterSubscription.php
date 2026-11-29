<?php

declare(strict_types=1);

namespace App\Subscription\Application\RegisterSubscription;

final readonly class RegisterSubscription
{
    /** @param array<string, mixed> $keys channel-specific keys, e.g. Web Push {p256dh, auth} */
    public function __construct(
        public string $clientAppId,
        public string $userId,
        public string $channel,
        public string $address,
        public array $keys = [],
        public ?string $userAgent = null,
    ) {
    }
}
