<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

/** A device as other modules may see it: published by the Subscription module. */
final readonly class Device
{
    /** @param array<string, string>|null $credentials */
    public function __construct(
        public string $subscriptionId,
        public string $channel,
        public string $address,
        public ?array $credentials,
        public bool $active,
    ) {
    }
}
