<?php

declare(strict_types=1);

namespace App\ClientApp\Application\CreateClientApp;

/** Returned once at creation: the plain secrets are never retrievable afterwards. */
final readonly class CreatedClientApp
{
    public function __construct(
        public string $id,
        public string $name,
        #[\SensitiveParameter]
        public string $plainApiKey,
        #[\SensitiveParameter]
        public string $plainSigningSecret,
        public string $vapidPublicKey,
        public bool $requireSignedRequests,
    ) {
    }
}
