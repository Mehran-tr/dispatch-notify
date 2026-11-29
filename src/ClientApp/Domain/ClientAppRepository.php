<?php

declare(strict_types=1);

namespace App\ClientApp\Domain;

use App\Shared\Domain\ClientAppId;

interface ClientAppRepository
{
    public function save(ClientApp $clientApp): void;

    public function byId(ClientAppId $id): ?ClientApp;

    public function byApiKeyHash(string $apiKeyHash): ?ClientApp;
}
