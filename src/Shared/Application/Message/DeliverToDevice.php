<?php

declare(strict_types=1);

namespace App\Shared\Application\Message;

/**
 * Integration message: "send this rendered payload to this one device".
 * Produced by the Notification module's fan-out, consumed by the Delivery module.
 *
 * Primitives only: the message is serialized onto RabbitMQ and must stay stable across deploys.
 * (notificationId, subscriptionId) is the idempotency key on the consumer side.
 */
final readonly class DeliverToDevice
{
    public function __construct(
        public string $clientAppId,
        public string $notificationId,
        public string $subscriptionId,
        /** JSON payload as the service worker / app receives it */
        public string $payload,
        public int $ttlSeconds,
        public string $urgency,
        /** Collapse key: a newer message with the same topic replaces the pending one */
        public ?string $topic,
        /** ISO-8601; after this the message is pointless (e.g. "driver arrives in 5 min") */
        public string $expiresAt,
    ) {
    }
}
