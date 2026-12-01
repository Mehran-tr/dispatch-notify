<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\WebPush;

use App\Shared\Application\Contract\VapidKeys;

final readonly class WebPushRequest
{
    public function __construct(
        public string $endpoint,
        public string $p256dh,
        public string $auth,
        public string $payload,
        public int $ttlSeconds,
        public string $urgency,
        public ?string $topic,
        public VapidKeys $vapid,
    ) {
    }
}
