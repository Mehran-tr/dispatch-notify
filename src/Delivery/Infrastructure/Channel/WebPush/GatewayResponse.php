<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\WebPush;

final readonly class GatewayResponse
{
    public function __construct(
        /** null when no HTTP response was received (DNS, TLS, timeout...) */
        public ?int $statusCode,
        public string $reason = '',
    ) {
    }
}
