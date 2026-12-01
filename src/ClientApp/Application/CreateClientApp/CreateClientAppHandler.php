<?php

declare(strict_types=1);

namespace App\ClientApp\Application\CreateClientApp;

use App\ClientApp\Application\Port\SecretCipher;
use App\ClientApp\Application\Port\VapidKeyGenerator;
use App\ClientApp\Domain\ApiKey;
use App\ClientApp\Domain\ClientApp;
use App\ClientApp\Domain\ClientAppCredentials;
use App\ClientApp\Domain\ClientAppRepository;
use App\Shared\Application\Bus\CommandHandler;
use App\Shared\Domain\ClientAppId;
use Psr\Clock\ClockInterface;

final readonly class CreateClientAppHandler implements CommandHandler
{
    public function __construct(
        private ClientAppRepository $clientApps,
        private SecretCipher $cipher,
        private VapidKeyGenerator $vapidKeys,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateClientApp $command): CreatedClientApp
    {
        $apiKey = ApiKey::generate();
        $signingSecret = 'dn_sig_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $vapid = $this->vapidKeys->generate();

        $clientApp = ClientApp::register(
            ClientAppId::generate(),
            $command->name,
            $apiKey,
            new ClientAppCredentials($this->cipher->encrypt($signingSecret), $vapid['publicKey'], $this->cipher->encrypt($vapid['privateKey'])),
            $command->requireSignedRequests,
            $this->clock->now(),
        );

        $this->clientApps->save($clientApp);

        return new CreatedClientApp(
            $clientApp->id()->toString(),
            $clientApp->name(),
            $apiKey->reveal(),
            $signingSecret,
            $vapid['publicKey'],
            $command->requireSignedRequests,
        );
    }
}
