<?php

declare(strict_types=1);

namespace App\ClientApp\Application\CreateClientApp;

final readonly class CreatedClientApp
{
    public function __construct(
        public string $id,
        public string $name,
        #[\SensitiveParameter]
        public string $plainApiKey,
    ) {
    }
}
