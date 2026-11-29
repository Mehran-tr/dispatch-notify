<?php

declare(strict_types=1);

namespace App\Subscription\Application\ListUserSubscriptions;

use App\Subscription\Domain\Subscription;

/** Read model returned to API clients. Deliberately excludes the endpoint and encryption keys. */
final readonly class SubscriptionView
{
    public function __construct(
        public string $id,
        public string $channel,
        public string $status,
        public ?string $userAgent,
        public string $createdAt,
        public string $lastSeenAt,
    ) {
    }

    public static function fromSubscription(Subscription $s): self
    {
        return new self(
            $s->id()->toString(),
            $s->channel()->value,
            $s->status()->value,
            $s->userAgent(),
            $s->createdAt()->format(\DATE_ATOM),
            $s->lastSeenAt()->format(\DATE_ATOM),
        );
    }
}
