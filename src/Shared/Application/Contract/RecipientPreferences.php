<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

/** Published contract of the Preference module, asked by the Notification fan-out. */
interface RecipientPreferences
{
    public function decide(
        ClientAppId $clientAppId,
        UserId $userId,
        string $type,
        string $category,
        string $urgency,
        \DateTimeImmutable $now,
    ): PreferenceDecision;
}
