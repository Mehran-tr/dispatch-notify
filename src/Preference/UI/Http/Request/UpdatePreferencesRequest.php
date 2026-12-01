<?php

declare(strict_types=1);

namespace App\Preference\UI\Http\Request;

use App\Preference\Domain\UserPreferences;
use Symfony\Component\Validator\Constraints as Assert;

/** Shape validation only; business rules live in UserPreferences / QuietHours. */
final readonly class UpdatePreferencesRequest
{
    /**
     * @param array{start?: string, end?: string}|null $quietHours
     * @param list<string>                             $mutedTypes
     * @param list<string>                             $mutedCategories
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Timezone]
        public string $timezone = 'UTC',
        #[Assert\Collection(fields: [
            'start' => [new Assert\NotBlank(), new Assert\Type('string')],
            'end' => [new Assert\NotBlank(), new Assert\Type('string')],
        ])]
        public ?array $quietHours = null,
        #[Assert\Count(max: UserPreferences::MAX_MUTED_TYPES)]
        #[Assert\All([new Assert\Type('string')])]
        public array $mutedTypes = [],
        #[Assert\All([new Assert\Choice(choices: UserPreferences::CATEGORIES)])]
        public array $mutedCategories = [],
    ) {
    }
}
