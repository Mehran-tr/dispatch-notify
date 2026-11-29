<?php

declare(strict_types=1);

namespace App\Subscription\Application\RegisterSubscription;

final readonly class RegistrationResult
{
    public function __construct(
        public string $subscriptionId,
        /** false when an existing subscription for the same address was renewed */
        public bool $created,
    ) {
    }
}
