<?php

declare(strict_types=1);

namespace App\Preference\Domain;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

interface UserPreferencesRepository
{
    public function save(UserPreferences $preferences): void;

    public function ofUser(ClientAppId $clientAppId, UserId $userId): ?UserPreferences;
}
