<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

/** Outcome of one notification on one device: published by the Delivery module. */
final readonly class DeliveryStatus
{
    public function __construct(
        public string $subscriptionId,
        public string $channel,
        public string $status,
        public int $attempts,
        public ?int $providerStatus,
        public ?string $failureKind,
        public ?string $error,
        public ?string $sentAt,
    ) {
    }
}
