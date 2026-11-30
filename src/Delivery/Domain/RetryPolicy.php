<?php

declare(strict_types=1);

namespace App\Delivery\Domain;

/**
 * Exponential backoff with "full jitter": the delay is uniform in [0, min(cap, base * 2^(n-1))].
 *
 * Jitter matters at this scale: when a push service has a 30-second outage, thousands of
 * deliveries fail at the same moment. Without jitter they all retry at the same moment too,
 * and hit the recovering service as a synchronized wave.
 *
 * A push service's Retry-After (sent with 429/503) is respected as a lower bound.
 */
final readonly class RetryPolicy
{
    /** @var \Closure(int): int */
    private \Closure $random;

    /** @param (\Closure(int): int)|null $random returns an int in [0, max]; injectable for deterministic tests */
    public function __construct(
        public int $maxAttempts = 5,
        public int $baseDelaySeconds = 2,
        public int $maxDelaySeconds = 600,
        ?\Closure $random = null,
    ) {
        if ($maxAttempts < 1 || $baseDelaySeconds < 1 || $maxDelaySeconds < $baseDelaySeconds) {
            throw new \InvalidArgumentException('Invalid retry policy configuration.');
        }

        $this->random = $random ?? static fn (int $max): int => random_int(0, $max);
    }

    public function canRetry(int $attemptsMade): bool
    {
        return $attemptsMade < $this->maxAttempts;
    }

    /** Seconds to wait before attempt number $attemptsMade + 1. Always >= 1. */
    public function delayAfter(int $attemptsMade, ?int $retryAfterSeconds = null): int
    {
        $exponent = max(0, min($attemptsMade - 1, 30));
        $ceiling = min($this->maxDelaySeconds, $this->baseDelaySeconds * (2 ** $exponent));
        $jittered = ($this->random)($ceiling);
        $floor = min(max(0, $retryAfterSeconds ?? 0), $this->maxDelaySeconds);

        return max(1, $jittered, $floor);
    }
}
