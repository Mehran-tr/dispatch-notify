<?php

declare(strict_types=1);

namespace App\ClientApp\Application\CreateClientApp;

final readonly class CreateClientApp
{
    public function __construct(
        public string $name,
        /** Reject unsigned requests. Leave off for browser demos, where a secret cannot be kept. */
        public bool $requireSignedRequests = false,
    ) {
    }
}
