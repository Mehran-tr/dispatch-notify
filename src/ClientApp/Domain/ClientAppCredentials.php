<?php

declare(strict_types=1);

namespace App\ClientApp\Domain;

/** The per-app secrets, already encrypted by the Application layer. */
final readonly class ClientAppCredentials
{
    public function __construct(
        public string $encryptedSigningSecret,
        /** base64url, safe to publish: browsers need it to subscribe */
        public string $vapidPublicKey,
        public string $encryptedVapidPrivateKey,
    ) {
    }
}
