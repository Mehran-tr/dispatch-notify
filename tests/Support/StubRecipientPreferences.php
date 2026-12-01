<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Contract\PreferenceDecision;
use App\Shared\Application\Contract\RecipientPreferences;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

final class StubRecipientPreferences implements RecipientPreferences
{
    public PreferenceDecision $decision;

    public function __construct()
    {
        $this->decision = PreferenceDecision::deliverNow();
    }

    public function decide(ClientAppId $clientAppId, UserId $userId, string $type, string $category, string $urgency, \DateTimeImmutable $now): PreferenceDecision
    {
        return $this->decision;
    }
}
