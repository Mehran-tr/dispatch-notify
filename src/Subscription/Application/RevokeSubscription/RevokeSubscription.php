<?php

declare(strict_types=1);

namespace App\Subscription\Application\RevokeSubscription;

final readonly class RevokeSubscription
{
    public function __construct(
        public string $clientAppId,
        public string $subscriptionId,
    ) {
    }
}
