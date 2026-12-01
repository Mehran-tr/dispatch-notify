<?php

declare(strict_types=1);

namespace App\Notification\Application\SendNotification;

final readonly class SendNotification
{
    /** @param array<array-key, mixed> $data */
    public function __construct(
        public string $clientAppId,
        public string $userId,
        public string $type,
        public string $title,
        public string $body = '',
        public ?string $url = null,
        public ?string $tag = null,
        public array $data = [],
        public ?int $ttlSeconds = null,
        public ?string $urgency = null,
        public ?string $idempotencyKey = null,
        public ?string $category = null,
        /** ISO-8601; null or past = send now */
        public ?string $sendAt = null,
    ) {
    }
}
