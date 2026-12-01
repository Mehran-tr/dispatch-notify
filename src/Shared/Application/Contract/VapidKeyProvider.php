<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

use App\Shared\Domain\ClientAppId;

/**
 * Published contract of the ClientApp module. Each tenant signs Web Push requests with its own
 * VAPID key pair, so one tenant's key problem (rotation, a push-service block) never affects another.
 */
interface VapidKeyProvider
{
    /** null when neither the app nor the deployment has keys configured */
    public function forClientApp(ClientAppId $clientAppId): ?VapidKeys;
}
