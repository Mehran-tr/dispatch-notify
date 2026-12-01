<?php

declare(strict_types=1);

namespace App\Preference\Application\UpdatePreferences;

final readonly class UpdatePreferences
{
    /**
     * @param list<string> $mutedTypes
     * @param list<string> $mutedCategories
     */
    public function __construct(
        public string $clientAppId,
        public string $userId,
        public string $timezone = 'UTC',
        public ?string $quietHoursStart = null,
        public ?string $quietHoursEnd = null,
        public array $mutedTypes = [],
        public array $mutedCategories = [],
    ) {
    }
}
