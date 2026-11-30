<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Domain;

use App\Delivery\Domain\Channel\SendResult;
use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryId;
use App\Delivery\Domain\DeliveryStatus;
use App\Delivery\Domain\FailureKind;
use App\Delivery\Domain\RetryPolicy;
use App\Shared\Domain\ClientAppId;
use PHPUnit\Framework\TestCase;

final class DeliveryTest extends TestCase
{
    private \DateTimeImmutable $now;
    private \DateTimeImmutable $expiresAt;
    private RetryPolicy $policy;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-11-29 10:00:00+00:00');
        $this->expiresAt = $this->now->modify('+1 hour');
        $this->policy = new RetryPolicy(maxAttempts: 3, baseDelaySeconds: 10, maxDelaySeconds: 600, random: static fn (int $max): int => $max);
    }

    public function testClaimStartsAnAttemptWithALease(): void
    {
        $d = $this->delivery();

        self::assertSame(DeliveryStatus::Sending, $d->status());
        self::assertSame(1, $d->attempts());
        self::assertEquals($this->now->modify('+'.Delivery::LEASE_SECONDS.' seconds'), $d->dueAt());
    }

    public function testSuccessIsFinalAndClearsTheLease(): void
    {
        $d = $this->delivery();

        self::assertNull($d->record(SendResult::sent(201), $this->now, $this->policy, $this->expiresAt));
        self::assertSame(DeliveryStatus::Sent, $d->status());
        self::assertNull($d->dueAt());
    }

    public function testTransientFailureSchedulesTheNextAttempt(): void
    {
        $d = $this->delivery();

        $retryIn = $d->record(SendResult::transientFailure('503', 503), $this->now, $this->policy, $this->expiresAt);

        self::assertSame(10, $retryIn);
        self::assertSame(DeliveryStatus::Retrying, $d->status());
        self::assertEquals($this->now->modify('+10 seconds'), $d->dueAt());
    }

    public function testOnlyTheExactNextAttemptMayBegin(): void
    {
        $d = $this->delivery();
        $d->record(SendResult::transientFailure('503'), $this->now, $this->policy, $this->expiresAt);

        self::assertFalse($d->beginAttempt(1, $this->now), 'stale duplicate of attempt 1');
        self::assertFalse($d->beginAttempt(3, $this->now), 'attempt from the future');
        self::assertTrue($d->beginAttempt(2, $this->now));
        self::assertFalse($d->beginAttempt(2, $this->now), 'duplicate of attempt 2 while it is in flight');
        self::assertSame(2, $d->attempts());
    }

    public function testGivesUpWhenTheAttemptBudgetIsSpent(): void
    {
        $d = $this->delivery();
        for ($attempt = 2; $attempt <= 3; ++$attempt) {
            $d->record(SendResult::transientFailure('503'), $this->now, $this->policy, $this->expiresAt);
            $d->beginAttempt($attempt, $this->now);
        }

        self::assertNull($d->record(SendResult::transientFailure('503'), $this->now, $this->policy, $this->expiresAt));
        self::assertSame(DeliveryStatus::Failed, $d->status());
        self::assertSame(FailureKind::Transient, $d->failureKind());
        self::assertStringStartsWith('Gave up after 3 attempts', (string) $d->error());
    }

    public function testDoesNotScheduleARetryBeyondTheNotificationExpiry(): void
    {
        $d = $this->delivery();

        self::assertNull($d->record(SendResult::transientFailure('503'), $this->now, $this->policy, $this->now->modify('+5 seconds')));
        self::assertSame(DeliveryStatus::Failed, $d->status());
    }

    public function testPermanentFailureIsFinal(): void
    {
        $d = $this->delivery();

        $d->record(SendResult::deviceGone('gone', 410), $this->now, $this->policy, $this->expiresAt);

        self::assertSame(DeliveryStatus::Failed, $d->status());
        self::assertSame(FailureKind::Permanent, $d->failureKind());
        self::assertTrue($d->status()->isFinal());
    }

    public function testRecordingTwiceIsAProgrammingError(): void
    {
        $d = $this->delivery();
        $d->record(SendResult::sent(201), $this->now, $this->policy, $this->expiresAt);

        $this->expectException(\LogicException::class);
        $d->record(SendResult::sent(201), $this->now, $this->policy, $this->expiresAt);
    }

    private function delivery(): Delivery
    {
        return Delivery::claim(DeliveryId::generate(), ClientAppId::generate(), '0192f0c1-0000-7000-8000-0000000000aa', '0192f0c1-0000-7000-8000-000000000001', 'web_push', $this->now);
    }
}
