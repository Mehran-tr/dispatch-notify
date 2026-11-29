<?php

declare(strict_types=1);

namespace App\ClientApp\Application\CreateClientApp;

use App\ClientApp\Domain\ApiKey;
use App\ClientApp\Domain\ClientApp;
use App\ClientApp\Domain\ClientAppRepository;
use App\Shared\Application\Bus\CommandHandler;
use App\Shared\Domain\ClientAppId;
use Psr\Clock\ClockInterface;

final readonly class CreateClientAppHandler implements CommandHandler
{
    public function __construct(
        private ClientAppRepository $clientApps,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateClientApp $command): CreatedClientApp
    {
        $apiKey = ApiKey::generate();
        $clientApp = ClientApp::register(ClientAppId::generate(), $command->name, $apiKey, $this->clock->now());

        $this->clientApps->save($clientApp);

        return new CreatedClientApp($clientApp->id()->toString(), $clientApp->name(), $apiKey->reveal());
    }
}
