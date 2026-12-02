<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Application;

use App\Shared\Application\Message\DeviceUnreachable;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use App\Subscription\Application\ExpireUnreachableDevice\ExpireUnreachableDeviceHandler;
use App\Subscription\Domain\Subscription;
use App\Subscription\Domain\SubscriptionId;
use App\Subscription\Domain\SubscriptionStatus;
use App\Subscription\Domain\WebPushAddress;
use App\Tests\Support\InlineTransactionManager;
use App\Tests\Support\InMemorySubscriptionRepository;
use App\Tests\Support\PushFixtures;
use App\Tests\Support\SpyMetrics;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ExpireUnreachableDeviceHandlerTest extends TestCase
{
    private InMemorySubscriptionRepository $subscriptions;
    private ExpireUnreachableDeviceHandler $handler;
    private Subscription $subscription;
    private SpyMetrics $metrics;

    protected function setUp(): void
    {
        $this->subscriptions = new InMemorySubscriptionRepository();
        $this->handler = new ExpireUnreachableDeviceHandler($this->subscriptions, new InlineTransactionManager(), new NullLogger(), $this->metrics = new SpyMetrics());
        $this->subscription = Subscription::register(
            SubscriptionId::generate(),
            ClientAppId::generate(),
            UserId::fromString('user-42'),
            WebPushAddress::from(PushFixtures::endpoint(), PushFixtures::P256DH, PushFixtures::AUTH),
            null,
            new \DateTimeImmutable('2026-11-29 10:00:00+00:00'),
        );
        $this->subscriptions->save($this->subscription);
    }

    public function testExpiresTheReportedDevice(): void
    {
        ($this->handler)($this->event($this->subscription->clientAppId()->toString()));

        self::assertSame(SubscriptionStatus::Expired, $this->subscription->status());
        self::assertSame(1, $this->metrics->count('devices_expired_total'));
        self::assertSame([], $this->subscriptions->activeOfUser($this->subscription->clientAppId(), UserId::fromString('user-42')));
    }

    public function testEventFromAnotherTenantChangesNothing(): void
    {
        ($this->handler)($this->event(ClientAppId::generate()->toString()));

        self::assertTrue($this->subscription->isActive());
    }

    public function testMalformedEventIsIgnored(): void
    {
        ($this->handler)(new DeviceUnreachable('nope', 'nope', 'gone', '2026-11-29T10:05:00+00:00'));

        self::assertTrue($this->subscription->isActive());
    }

    private function event(string $clientAppId): DeviceUnreachable
    {
        return new DeviceUnreachable($clientAppId, $this->subscription->id()->toString(), 'Subscription expired or was unsubscribed.', '2026-11-29T10:05:00+00:00');
    }
}
