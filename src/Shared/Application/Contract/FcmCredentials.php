<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

/** A Google service account allowed to send through Firebase Cloud Messaging (HTTP v1 API). */
final readonly class FcmCredentials
{
    public function __construct(
        public string $projectId,
        public string $clientEmail,
        #[\SensitiveParameter]
        public string $privateKeyPem,
        public string $tokenUri = 'https://oauth2.googleapis.com/token',
    ) {
    }
}
