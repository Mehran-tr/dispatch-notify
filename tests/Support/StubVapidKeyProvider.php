<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Contract\VapidKeyProvider;
use App\Shared\Application\Contract\VapidKeys;
use App\Shared\Domain\ClientAppId;

final class StubVapidKeyProvider implements VapidKeyProvider
{
    public function __construct(private readonly bool $configured = true)
    {
    }

    public function forClientApp(ClientAppId $clientAppId): ?VapidKeys
    {
        return $this->configured
            ? new VapidKeys('mailto:test@example.com', FixedVapidKeyGenerator::PUBLIC_KEY, FixedVapidKeyGenerator::PRIVATE_KEY)
            : null;
    }
}
