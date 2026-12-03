<?php

declare(strict_types=1);

namespace App\ClientApp\Application\ConfigureFcm;

use App\ClientApp\Application\Port\SecretCipher;
use App\ClientApp\Domain\ClientAppRepository;
use App\ClientApp\Domain\Exception\ClientAppNotFound;
use App\ClientApp\Domain\FcmServiceAccount;
use App\Shared\Application\Bus\CommandHandler;
use App\Shared\Domain\ClientAppId;

/** Stores the app's Firebase service account, validated and encrypted (like the VAPID private key). */
final readonly class ConfigureFcmHandler implements CommandHandler
{
    public function __construct(
        private ClientAppRepository $clientApps,
        private SecretCipher $cipher,
    ) {
    }

    /** @return string the Firebase project ID, for confirmation */
    public function __invoke(ConfigureFcm $command): string
    {
        $clientApp = $this->clientApps->byId(ClientAppId::fromString($command->clientAppId))
            ?? throw ClientAppNotFound::withId($command->clientAppId);

        $serviceAccount = FcmServiceAccount::fromJson($command->serviceAccountJson);
        $clientApp->configureFcm($this->cipher->encrypt($serviceAccount->toJson()));
        $this->clientApps->save($clientApp);

        return $serviceAccount->projectId;
    }
}
