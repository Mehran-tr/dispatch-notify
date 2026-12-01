<?php

declare(strict_types=1);

namespace App\Notification\Application\Port;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

/**
 * Anti-spam guard for bulk traffic: at most N campaign notifications per user per window.
 * Transactional notifications are never capped. They are what the user is waiting for.
 */
interface FrequencyCap
{
    /** Consumes one unit of the user's allowance; false when the allowance is used up. */
    public function tryConsume(ClientAppId $clientAppId, UserId $userId): bool;
}
