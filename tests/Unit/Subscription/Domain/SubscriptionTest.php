<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Domain;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use App\Subscription\Domain\Subscription;
use App\Subscription\Domain\SubscriptionId;
use App\Subscription\Domain\SubscriptionStatus;
use App\Subscription\Domain\WebPushAddress;
use App\Tests\Support\PushFixtures;
use PHPUnit\Framework\TestCase;

final class SubscriptionTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-11-23 10:00:00+00:00');
    }

    public function testNewSubscriptionIsActive(): void
    {
        $s = $this->subscription();

        self::assertTrue($s->isActive());
        self::assertEquals($this->now, $s->lastSeenAt());
        self::assertNull($s->revokedAt());
    }

    public function testRevokeIsIdempotentAndKeepsFirstTimestamp(): void
    {
        $s = $this->subscription();
        $first = $this->now->modify('+1 hour');

        $s->revoke($first);
        $s->revoke($first->modify('+1 hour'));

        self::assertSame(SubscriptionStatus::Revoked, $s->status());
        self::assertEquals($first, $s->revokedAt());
    }

    public function testRenewReactivatesAndMovesDeviceToNewUser(): void
    {
        $s = $this->subscription();
        $s->revoke($this->now);
        $later = $this->now->modify('+1 day');

        $s->renew(UserId::fromString('user-2'), $this->address(), 'Firefox', $later);

        self::assertTrue($s->isActive());
        self::assertSame('user-2', $s->userId()->toString());
        self::assertSame('Firefox', $s->userAgent());
        self::assertEquals($later, $s->lastSeenAt());
        self::assertNull($s->revokedAt());
    }

    public function testRenewWithDifferentAddressIsAProgrammingError(): void
    {
        $this->expectException(\LogicException::class);

        $this->subscription()->renew(
            UserId::fromString('user-1'),
            WebPushAddress::from(PushFixtures::endpoint('other'), PushFixtures::P256DH, PushFixtures::AUTH),
            null,
            $this->now,
        );
    }

    public function testExpiresWhenThePushServiceReportsTheDeviceGone(): void
    {
        $s = $this->subscription();

        self::assertTrue($s->expire('410 Gone', $this->now));
        self::assertFalse($s->expire('410 Gone again', $this->now), 'repeated reports are no-ops');
        self::assertSame(SubscriptionStatus::Expired, $s->status());
        self::assertFalse($s->isActive());
        self::assertSame('410 Gone', $s->expiryReason());
    }

    public function testRevokedSubscriptionStaysRevoked(): void
    {
        $s = $this->subscription();
        $s->revoke($this->now);

        self::assertFalse($s->expire('410 Gone', $this->now));
        self::assertSame(SubscriptionStatus::Revoked, $s->status());
    }

    public function testReRegisteringReactivatesAnExpiredDevice(): void
    {
        $s = $this->subscription();
        $s->expire('410 Gone', $this->now);

        $s->renew(UserId::fromString('user-1'), $this->address(), null, $this->now->modify('+1 day'));

        self::assertTrue($s->isActive());
        self::assertNull($s->expiredAt());
        self::assertNull($s->expiryReason());
    }

    public function testUserAgentIsTrimmedAndTruncated(): void
    {
        $s = Subscription::register(SubscriptionId::generate(), ClientAppId::generate(), UserId::fromString('u'), $this->address(), '  '.str_repeat('x', 600).' ', $this->now);

        self::assertSame(Subscription::USER_AGENT_MAX_LENGTH, mb_strlen((string) $s->userAgent()));
    }

    private function subscription(): Subscription
    {
        return Subscription::register(
            SubscriptionId::generate(),
            ClientAppId::generate(),
            UserId::fromString('user-1'),
            $this->address(),
            'Chrome',
            $this->now,
        );
    }

    private function address(): WebPushAddress
    {
        return WebPushAddress::from(PushFixtures::endpoint(), PushFixtures::P256DH, PushFixtures::AUTH);
    }
}
