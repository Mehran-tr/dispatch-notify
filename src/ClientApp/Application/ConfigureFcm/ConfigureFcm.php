<?php

declare(strict_types=1);

namespace App\ClientApp\Application\ConfigureFcm;

final readonly class ConfigureFcm
{
    public function __construct(
        public string $clientAppId,
        #[\SensitiveParameter]
        public string $serviceAccountJson,
    ) {
    }
}
