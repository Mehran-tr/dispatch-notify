<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

use App\Shared\Domain\ClientAppId;

/** Published contract of the ClientApp module: each tenant sends FCM through its own Firebase project. */
interface FcmCredentialsProvider
{
    /** null when neither the app nor the deployment has FCM configured */
    public function forClientApp(ClientAppId $clientAppId): ?FcmCredentials;
}
