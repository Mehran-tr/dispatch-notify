<?php

declare(strict_types=1);

namespace App\Preference\Infrastructure\Contract;

use App\Preference\Domain\UserPreferencesRepository;
use App\Shared\Application\Contract\PreferenceDecision;
use App\Shared\Application\Contract\RecipientPreferences;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

/** Publishes the Preference module's decision through the Shared contract. */
final readonly class RepositoryRecipientPreferences implements RecipientPreferences
{
    public function __construct(private UserPreferencesRepository $preferences)
    {
    }

    public function decide(ClientAppId $clientAppId, UserId $userId, string $type, string $category, string $urgency, \DateTimeImmutable $now): PreferenceDecision
    {
        $preferences = $this->preferences->ofUser($clientAppId, $userId);
        if (null === $preferences) {
            return PreferenceDecision::deliverNow();
        }

        $d = $preferences->decide($type, $category, $urgency, $now);

        return match ($d['decision']) {
            'suppress' => PreferenceDecision::suppress($d['reason'] ?? 'Muted by the user.'),
            'defer' => null === $d['until'] ? PreferenceDecision::deliverNow() : PreferenceDecision::deferUntil($d['until'], $d['reason'] ?? 'Quiet hours.'),
            'deliver' => PreferenceDecision::deliverNow(),
        };
    }
}
