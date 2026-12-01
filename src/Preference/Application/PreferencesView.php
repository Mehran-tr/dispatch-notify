<?php

declare(strict_types=1);

namespace App\Preference\Application;

use App\Preference\Domain\UserPreferences;

final readonly class PreferencesView
{
    /**
     * @param array{start: string, end: string}|null $quietHours
     * @param list<string>                           $mutedTypes
     * @param list<string>                           $mutedCategories
     */
    public function __construct(
        public string $userId,
        public string $timezone,
        public ?array $quietHours,
        public array $mutedTypes,
        public array $mutedCategories,
        public ?string $updatedAt,
    ) {
    }

    public static function of(UserPreferences $p): self
    {
        $quiet = $p->quietHours();

        return new self(
            $p->userId()->toString(),
            $p->timezone(),
            null === $quiet ? null : ['start' => $quiet->start(), 'end' => $quiet->end()],
            $p->mutedTypes(),
            $p->mutedCategories(),
            $p->updatedAt()->format(\DATE_ATOM),
        );
    }

    /** What a user without stored preferences gets: everything, any time. */
    public static function defaults(string $userId): self
    {
        return new self($userId, 'UTC', null, [], [], null);
    }
}
