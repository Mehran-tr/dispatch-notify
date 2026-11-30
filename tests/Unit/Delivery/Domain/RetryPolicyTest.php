<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Domain;

use App\Delivery\Domain\RetryPolicy;
use PHPUnit\Framework\TestCase;

final class RetryPolicyTest extends TestCase
{
    public function testCeilingGrowsExponentiallyUpToTheCap(): void
    {
        $maxJitter = new RetryPolicy(maxAttempts: 10, baseDelaySeconds: 2, maxDelaySeconds: 60, random: static fn (int $max): int => $max);

        self::assertSame([2, 4, 8, 16, 32, 60, 60], array_map($maxJitter->delayAfter(...), [1, 2, 3, 4, 5, 6, 7]));
    }

    public function testJitterIsDrawnBetweenZeroAndTheCeiling(): void
    {
        $seen = [];
        $policy = new RetryPolicy(random: static function (int $max) use (&$seen): int {
            $seen[] = $max;

            return intdiv($max, 2);
        });

        self::assertSame(4, $policy->delayAfter(3));
        self::assertSame([8], $seen);
    }

    public function testDelayIsNeverZero(): void
    {
        $minJitter = new RetryPolicy(random: static fn (int $max): int => 0);

        self::assertSame(1, $minJitter->delayAfter(1));
    }

    public function testRetryAfterIsALowerBoundButCapped(): void
    {
        $minJitter = new RetryPolicy(maxDelaySeconds: 600, random: static fn (int $max): int => 0);

        self::assertSame(120, $minJitter->delayAfter(1, retryAfterSeconds: 120));
        self::assertSame(600, $minJitter->delayAfter(1, retryAfterSeconds: 86_400));
    }

    public function testAttemptBudget(): void
    {
        $policy = new RetryPolicy(maxAttempts: 3);

        self::assertTrue($policy->canRetry(2));
        self::assertFalse($policy->canRetry(3));
    }

    public function testRejectsNonsenseConfiguration(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new RetryPolicy(maxAttempts: 0);
    }
}
