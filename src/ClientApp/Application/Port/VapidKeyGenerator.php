<?php

declare(strict_types=1);

namespace App\ClientApp\Application\Port;

interface VapidKeyGenerator
{
    /** @return array{publicKey: string, privateKey: string} base64url-encoded P-256 key pair */
    public function generate(): array;
}
