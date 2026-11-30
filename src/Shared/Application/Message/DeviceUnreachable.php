<?php

declare(strict_types=1);

namespace App\Shared\Application\Message;

/**
 * Integration event: a push service said this device will never accept messages again
 * (HTTP 404/410). Published by Delivery through the outbox, consumed by Subscription.
 */
final readonly class DeviceUnreachable
{
    public function __construct(
        public string $clientAppId,
        public string $subscriptionId,
        public string $reason,
        /** ISO-8601 */
        public string $detectedAt,
    ) {
    }
}
