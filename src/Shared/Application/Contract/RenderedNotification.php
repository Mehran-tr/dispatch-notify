<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

/** A notification ready to be sent to any of the user's devices: published by the Notification module. */
final readonly class RenderedNotification
{
    public function __construct(
        public string $clientAppId,
        public string $notificationId,
        public string $payload,
        public int $ttlSeconds,
        public string $urgency,
        public ?string $topic,
        /** ISO-8601 */
        public string $expiresAt,
        /** "transactional" | "bulk": selects the delivery lane */
        public string $category,
    ) {
    }
}
