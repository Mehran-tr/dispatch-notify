<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\ClientApp\Domain\ClientApp;
use App\ClientApp\Domain\ClientAppRepository;
use App\Shared\Domain\ClientAppId;

final class InMemoryClientAppRepository implements ClientAppRepository
{
    /** @var array<string, ClientApp> */
    public array $apps = [];

    public function save(ClientApp $clientApp): void
    {
        $this->apps[$clientApp->id()->toString()] = $clientApp;
    }

    public function byId(ClientAppId $id): ?ClientApp
    {
        return $this->apps[$id->toString()] ?? null;
    }

    public function byApiKeyHash(string $apiKeyHash): ?ClientApp
    {
        foreach ($this->apps as $app) {
            if ($app->apiKeyHash() === $apiKeyHash) {
                return $app;
            }
        }

        return null;
    }
}
