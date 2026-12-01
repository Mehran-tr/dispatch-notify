<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

final readonly class VapidKeys
{
    public function __construct(
        /** "mailto:" or "https:" contact the push service can use (RFC 8292) */
        public string $subject,
        public string $publicKey,
        #[\SensitiveParameter]
        public string $privateKey,
    ) {
    }
}
