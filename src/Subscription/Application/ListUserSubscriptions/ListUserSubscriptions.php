<?php

declare(strict_types=1);

namespace App\Subscription\Application\ListUserSubscriptions;

final readonly class ListUserSubscriptions
{
    public function __construct(
        public string $clientAppId,
        public string $userId,
    ) {
    }
}
