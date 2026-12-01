<?php

declare(strict_types=1);

namespace App\ClientApp\Infrastructure\Crypto;

use App\ClientApp\Application\Port\VapidKeyGenerator;
use Minishlink\WebPush\VAPID;

final readonly class MinishlinkVapidKeyGenerator implements VapidKeyGenerator
{
    public function generate(): array
    {
        $keys = VAPID::createVapidKeys();
        \assert(\is_string($keys['publicKey']));
        \assert(\is_string($keys['privateKey']));

        return ['publicKey' => $keys['publicKey'], 'privateKey' => $keys['privateKey']];
    }
}
