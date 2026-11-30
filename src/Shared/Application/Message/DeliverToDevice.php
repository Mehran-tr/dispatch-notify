<?php

declare(strict_types=1);

namespace App\Shared\Application\Message;

use App\Shared\Application\Contract\RenderedNotification;

/**
 * Integration message: "send this rendered payload to this one device".
 * Produced by the Notification module's fan-out, consumed by the Delivery module.
 *
 * Primitives only: the message is serialized onto RabbitMQ and must stay stable across deploys.
 * (notificationId, subscriptionId) is the idempotency key on the consumer side, and `attempt`
 * tells the consumer which retry this is, so stale duplicates can be told apart from real retries.
 */
final readonly class DeliverToDevice
{
    public const string CATEGORY_TRANSACTIONAL = 'transactional';
    public const string CATEGORY_BULK = 'bulk';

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
        /** 1 for the first try, 2 for the first retry... */
        public int $attempt = 1,
        public string $category = self::CATEGORY_TRANSACTIONAL,
    ) {
    }

    public static function for(RenderedNotification $notification, string $subscriptionId, int $attempt = 1): self
    {
        return new self(
            $notification->clientAppId,
            $notification->notificationId,
            $subscriptionId,
            $notification->payload,
            $notification->ttlSeconds,
            $notification->urgency,
            $notification->topic,
            $notification->expiresAt,
            $attempt,
            $notification->category,
        );
    }

    public function withAttempt(int $attempt): self
    {
        return new self(
            $this->clientAppId,
            $this->notificationId,
            $this->subscriptionId,
            $this->payload,
            $this->ttlSeconds,
            $this->urgency,
            $this->topic,
            $this->expiresAt,
            $attempt,
            $this->category,
        );
    }

    public function isBulk(): bool
    {
        return self::CATEGORY_BULK === $this->category;
    }
}
