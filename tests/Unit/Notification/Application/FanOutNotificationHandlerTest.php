<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\Application;

use App\Notification\Application\FanOut\FanOutNotification;
use App\Notification\Application\FanOut\FanOutNotificationHandler;
use App\Notification\Domain\Content;
use App\Notification\Domain\Notification;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationStatus;
use App\Notification\Domain\Urgency;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use App\Tests\Support\InlineTransactionManager;
use App\Tests\Support\InMemoryNotificationRepository;
use App\Tests\Support\SpyMessagePublisher;
use App\Tests\Support\StubDeviceDirectory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class FanOutNotificationHandlerTest extends TestCase
{
    private InMemoryNotificationRepository $notifications;
    private StubDeviceDirectory $devices;
    private SpyMessagePublisher $publisher;
    private FanOutNotificationHandler $handler;

    protected function setUp(): void
    {
        $this->notifications = new InMemoryNotificationRepository();
        $this->devices = new StubDeviceDirectory();
        $this->publisher = new SpyMessagePublisher();
        $this->handler = new FanOutNotificationHandler(
            $this->notifications,
            $this->devices,
            $this->publisher,
            new InlineTransactionManager(),
            new MockClock('2026-11-24 10:00:05'),
            new NullLogger(),
        );
    }

    public function testPublishesOneDeliveryPerActiveDevice(): void
    {
        $this->devices
            ->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000001', 'phone'))
            ->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000002', 'laptop'))
            ->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000003', 'old', active: false));
        $notification = $this->storedNotification();

        ($this->handler)(new FanOutNotification($notification->id()->toString()));

        $deliveries = $this->publisher->ofType(DeliverToDevice::class);
        self::assertCount(2, $deliveries);
        self::assertSame($notification->pushPayload(), $deliveries[0]->payload);
        self::assertSame('order-42', $deliveries[0]->topic);
        self::assertSame('high', $deliveries[0]->urgency);
        self::assertSame(1, $deliveries[0]->attempt);
        self::assertFalse($deliveries[0]->isBulk());
        self::assertSame(NotificationStatus::Dispatched, $notification->status());
        self::assertSame(2, $notification->deviceCount());
    }

    public function testRedeliveredJobDoesNotFanOutTwice(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice('0192f0c1-0000-7000-8000-000000000001'));
        $notification = $this->storedNotification();
        $message = new FanOutNotification($notification->id()->toString());

        ($this->handler)($message);
        ($this->handler)($message);

        self::assertCount(1, $this->publisher->published);
    }

    public function testUserWithoutDevicesIsDispatchedToZeroDevices(): void
    {
        $notification = $this->storedNotification();

        ($this->handler)(new FanOutNotification($notification->id()->toString()));

        self::assertSame([], $this->publisher->published);
        self::assertSame(0, $notification->deviceCount());
    }

    public function testUnknownNotificationIsIgnored(): void
    {
        ($this->handler)(new FanOutNotification(NotificationId::generate()->toString()));

        self::assertSame([], $this->publisher->published);
    }

    private function storedNotification(): Notification
    {
        $notification = Notification::accept(
            NotificationId::generate(),
            ClientAppId::generate(),
            UserId::fromString('user-42'),
            'order.shipped',
            Content::create('Your order is on its way', 'Arrives today', '/orders/42', 'order-42'),
            3600,
            Urgency::High,
            null,
            str_repeat('a', 64),
            new \DateTimeImmutable('2026-11-24 10:00:00+00:00'),
        );
        $this->notifications->save($notification);

        return $notification;
    }
}
