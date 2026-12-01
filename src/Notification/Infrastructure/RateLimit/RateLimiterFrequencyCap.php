<?php

declare(strict_types=1);

namespace App\Notification\Infrastructure\RateLimit;

use App\Notification\Application\Port\FrequencyCap;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Fixed window in Redis, shared by every worker (config/packages/rate_limiter.yaml: bulk_per_user). */
final readonly class RateLimiterFrequencyCap implements FrequencyCap
{
    public function __construct(private RateLimiterFactoryInterface $bulkPerUserLimiter)
    {
    }

    public function tryConsume(ClientAppId $clientAppId, UserId $userId): bool
    {
        return $this->bulkPerUserLimiter
            ->create($clientAppId->toString().'|'.$userId->toString())
            ->consume()
            ->isAccepted();
    }
}
