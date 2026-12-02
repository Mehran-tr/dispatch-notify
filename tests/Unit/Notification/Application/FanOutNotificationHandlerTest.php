<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\Application;

use App\Notification\Application\FanOut\FanOutNotification;
use App\Notification\Application\FanOut\FanOutNotificationHandler;
use App\Notification\Domain\Category;
use App\Notification\Domain\Content;
use App\Notification\Domain\Notification;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationStatus;
use App\Notification\Domain\Urgency;
use App\Shared\Application\Contract\PreferenceDecision;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use App\Tests\Support\InlineTransactionManager;
use App\Tests\Support\InMemoryNotificationRepository;
use App\Tests\Support\SpyMessagePublisher;
use App\Tests\Support\SpyMetrics;
use App\Tests\Support\StubDeviceDirectory;
use App\Tests\Support\StubFrequencyCap;
use App\Tests\Support\StubRecipientPreferences;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class FanOutNotificationHandlerTest extends TestCase
{
    private InMemoryNotificationRepository $notifications;
    private StubDeviceDirectory $devices;
    private StubRecipientPreferences $preferences;
    private StubFrequencyCap $cap;
    private SpyMessagePublisher $publisher;
    private MockClock $clock;
    private SpyMetrics $metrics;

    protected function setUp(): void
    {
        $this->notifications = new InMemoryNotificationRepository();
        $this->devices = new StubDeviceDirectory();
        $this->preferences = new StubRecipientPreferences();
        $this->cap = new StubFrequencyCap();
        $this->publisher = new SpyMessagePublisher();
        $this->clock = new MockClock('2026-11-24 10:00:05');
        $this->metrics = new SpyMetrics();
    }

    public function testPublishesOneDeliveryPerActiveDevice(): void
    {
        $this->devices
            ->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000001', 'phone'))
            ->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000002', 'laptop'))
            ->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000003', 'old', active: false));
        $notification = $this->storedNotification();

        $this->fanOut($notification);

        $deliveries = $this->publisher->ofType(DeliverToDevice::class);
        self::assertCount(2, $deliveries);
        self::assertSame($notification->pushPayload(), $deliveries[0]->payload);
        self::assertSame('order-42', $deliveries[0]->topic);
        self::assertSame(1, $deliveries[0]->attempt);
        self::assertSame(NotificationStatus::Dispatched, $notification->status());
        self::assertSame(2, $notification->deviceCount());
        self::assertSame(1, $this->metrics->count('fanout_decisions_total', ['decision' => 'dispatched']));
        self::assertSame([5.0], $this->metrics->observations['dispatch_lag_seconds'] ?? null, 'created 10:00:00, fanned out 10:00:05');
    }

    public function testRedeliveredJobDoesNotFanOutTwice(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000001'));
        $notification = $this->storedNotification();

        $this->fanOut($notification);
        $this->fanOut($notification);

        self::assertCount(1, $this->publisher->published);
    }

    public function testMutedNotificationIsSuppressed(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000001'));
        $this->preferences->decision = PreferenceDecision::suppress('User muted notifications of type "order.shipped".');
        $notification = $this->storedNotification();

        $this->fanOut($notification);

        self::assertSame(NotificationStatus::Suppressed, $notification->status());
        self::assertStringContainsString('muted', (string) $notification->suppressionReason());
        self::assertSame([], $this->publisher->published);
    }

    public function testQuietHoursDeferAndRequeueTheJob(): void
    {
        $until = new \DateTimeImmutable('2026-11-24 10:30:05+00:00');
        $this->preferences->decision = PreferenceDecision::deferUntil($until, 'Quiet hours');
        $notification = $this->storedNotification();

        $this->fanOut($notification);

        self::assertSame(NotificationStatus::Deferred, $notification->status());
        self::assertEquals($until, $notification->deferredUntil());
        self::assertCount(1, $this->publisher->ofType(FanOutNotification::class));
        self::assertSame([1800], $this->publisher->delays);
    }

    public function testDeferredJobArrivingEarlyWaitsForTheRest(): void
    {
        $this->preferences->decision = PreferenceDecision::deferUntil(new \DateTimeImmutable('2026-11-24 10:30:05+00:00'), 'Quiet hours');
        $notification = $this->storedNotification();
        $this->fanOut($notification);
        $this->publisher->published = $this->publisher->delays = [];

        $this->clock->modify('+10 minutes');
        $this->fanOut($notification);

        self::assertSame(NotificationStatus::Deferred, $notification->status());
        self::assertSame([1200], $this->publisher->delays, 'remaining 20 minutes');
    }

    public function testDeferralPastExpirySuppressesInstead(): void
    {
        $this->preferences->decision = PreferenceDecision::deferUntil(new \DateTimeImmutable('2026-11-24 18:00:00+00:00'), 'Quiet hours');
        $notification = $this->storedNotification(ttl: 600);

        $this->fanOut($notification);

        self::assertSame(NotificationStatus::Suppressed, $notification->status());
        self::assertSame([], $this->publisher->published);
    }

    public function testScheduledNotificationIsNotSentEarly(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000001'));
        $notification = $this->storedNotification(sendAt: new \DateTimeImmutable('2026-11-24 12:00:00+00:00'));

        $this->fanOut($notification);

        self::assertSame(NotificationStatus::Scheduled, $notification->status());
        self::assertSame([], $this->publisher->ofType(DeliverToDevice::class));
        self::assertCount(1, $this->publisher->ofType(FanOutNotification::class));
    }

    public function testCancelledNotificationIsNeverSent(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000001'));
        $notification = $this->storedNotification();
        $notification->cancel($this->clock->now());

        $this->fanOut($notification);

        self::assertSame([], $this->publisher->published);
    }

    public function testBulkBeyondTheFrequencyCapIsSuppressed(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000001'));
        $this->cap = new StubFrequencyCap(allowance: 1);

        $first = $this->storedNotification(category: Category::Bulk);
        $second = $this->storedNotification(category: Category::Bulk);
        $this->fanOut($first);
        $this->fanOut($second);

        self::assertSame(NotificationStatus::Dispatched, $first->status());
        self::assertSame(NotificationStatus::Suppressed, $second->status());
    }

    public function testTransactionalNotificationsAreNeverCapped(): void
    {
        $this->cap = new StubFrequencyCap(allowance: 0);
        $notification = $this->storedNotification();

        $this->fanOut($notification);

        self::assertSame(NotificationStatus::Dispatched, $notification->status());
        self::assertSame(0, $this->cap->consumed);
    }

    public function testUnknownNotificationIsIgnored(): void
    {
        $this->handler()(new FanOutNotification(NotificationId::generate()->toString()));

        self::assertSame([], $this->publisher->published);
    }

    private function fanOut(Notification $notification): void
    {
        $this->handler()(new FanOutNotification($notification->id()->toString()));
    }

    private function handler(): FanOutNotificationHandler
    {
        return new FanOutNotificationHandler(
            $this->notifications,
            $this->devices,
            $this->preferences,
            $this->cap,
            $this->publisher,
            new InlineTransactionManager(),
            $this->clock,
            new NullLogger(),
            $this->metrics,
        );
    }

    private function storedNotification(int $ttl = 3600, ?\DateTimeImmutable $sendAt = null, Category $category = Category::Transactional): Notification
    {
        $notification = Notification::accept(
            NotificationId::generate(),
            ClientAppId::generate(),
            UserId::fromString('user-42'),
            'order.shipped',
            Content::create('Your order is on its way', 'Arrives today', '/orders/42', 'order-42'),
            $ttl,
            Urgency::High,
            null,
            str_repeat('a', 64),
            new \DateTimeImmutable('2026-11-24 10:00:00+00:00'),
            $category,
            $sendAt,
        );
        $this->notifications->save($notification);

        return $notification;
    }
}
