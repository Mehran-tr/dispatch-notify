<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\ClientApp\Application\Port\VapidKeyGenerator;

/** A valid-looking, fixed P-256 key pair. The fake push gateway never verifies signatures. */
final class FixedVapidKeyGenerator implements VapidKeyGenerator
{
    public const string PUBLIC_KEY = 'BA5Gn1ajd2ZWsrZsGnpUpxz6b7lL3TP3gNIMwZnF7B9JiTRh3lhGpX9fH6wTSsm1YD9ZTvwmBe8wQbZKf8hW3uQ';
    public const string PRIVATE_KEY = 'X9nqUx2oKFOK1w5pGgXHbBW5H8yBYdfZ8oyvoMaxd9Y';

    public function generate(): array
    {
        return ['publicKey' => self::PUBLIC_KEY, 'privateKey' => self::PRIVATE_KEY];
    }
}
