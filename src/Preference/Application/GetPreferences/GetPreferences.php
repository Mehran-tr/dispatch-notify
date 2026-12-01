<?php

declare(strict_types=1);

namespace App\Preference\Application\GetPreferences;

final readonly class GetPreferences
{
    public function __construct(
        public string $clientAppId,
        public string $userId,
    ) {
    }
}
