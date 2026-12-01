<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Notification\Application\Port\FrequencyCap;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

final class StubFrequencyCap implements FrequencyCap
{
    public int $consumed = 0;

    public function __construct(private readonly int $allowance = \PHP_INT_MAX)
    {
    }

    public function tryConsume(ClientAppId $clientAppId, UserId $userId): bool
    {
        return ++$this->consumed <= $this->allowance;
    }
}
