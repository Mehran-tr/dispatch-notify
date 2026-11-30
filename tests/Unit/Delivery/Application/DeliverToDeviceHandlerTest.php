<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Application;

use App\Delivery\Application\ChannelSenderRegistry;
use App\Delivery\Application\DeliverToDevice\DeliverToDeviceHandler;
use App\Delivery\Domain\DeliveryStatus;
use App\Delivery\Domain\FailureKind;
use App\Delivery\Infrastructure\Channel\WebPush\WebPushSender;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Domain\ClientAppId;
use App\Tests\Support\FakeWebPushGateway;
use App\Tests\Support\InlineTransactionManager;
use App\Tests\Support\InMemoryDeliveryRepository;
use App\Tests\Support\StubDeviceDirectory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class DeliverToDeviceHandlerTest extends TestCase
{
    private const string DEVICE = '0192f0c1-0000-7000-8000-000000000001';
    private const string NOTIFICATION = '0192f0c1-0000-7000-8000-0000000000aa';

    private InMemoryDeliveryRepository $deliveries;
    private StubDeviceDirectory $devices;
    private FakeWebPushGateway $pushService;
    private MockClock $clock;
    private DeliverToDeviceHandler $handler;

    protected function setUp(): void
    {
        $this->deliveries = new InMemoryDeliveryRepository();
        $this->devices = new StubDeviceDirectory();
        $this->pushService = new FakeWebPushGateway();
        $this->clock = new MockClock('2026-11-24 10:00:00');
        $this->handler = new DeliverToDeviceHandler(
            $this->deliveries,
            $this->devices,
            new ChannelSenderRegistry([new WebPushSender($this->pushService)]),
            new InlineTransactionManager(),
            $this->clock,
            new NullLogger(),
        );
    }

    public function testSendsAndRecordsSuccess(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE));

        ($this->handler)($this->message());

        $delivery = $this->deliveries->byNotificationAndDevice(self::NOTIFICATION, self::DEVICE);
        self::assertNotNull($delivery);
        self::assertSame(DeliveryStatus::Sent, $delivery->status());
        self::assertSame(201, $delivery->providerStatus());
        self::assertCount(1, $this->pushService->sent);
        self::assertSame('order-42', $this->pushService->sent[0]->topic);
    }

    public function testDuplicateMessageIsSentOnlyOnce(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE));

        ($this->handler)($this->message());
        ($this->handler)($this->message());

        self::assertCount(1, $this->pushService->sent);
        self::assertSame(1, $this->deliveries->count());
    }

    public function testGoneSubscriptionIsAPermanentFailure(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE, 'gone'));

        ($this->handler)($this->message());

        $delivery = $this->deliveries->byNotificationAndDevice(self::NOTIFICATION, self::DEVICE);
        self::assertNotNull($delivery);
        self::assertSame(DeliveryStatus::Failed, $delivery->status());
        self::assertSame(FailureKind::Permanent, $delivery->failureKind());
        self::assertSame(410, $delivery->providerStatus());
    }

    public function testProviderOutageIsATransientFailure(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE, 'flaky'));

        ($this->handler)($this->message());

        self::assertSame(FailureKind::Transient, $this->deliveries->byNotificationAndDevice(self::NOTIFICATION, self::DEVICE)?->failureKind());
    }

    public function testRevokedDeviceIsNotContacted(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE, active: false));

        ($this->handler)($this->message());

        self::assertSame([], $this->pushService->sent);
        self::assertSame(DeliveryStatus::Failed, $this->deliveries->byNotificationAndDevice(self::NOTIFICATION, self::DEVICE)?->status());
    }

    public function testExpiredMessageIsNotSent(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE));
        $this->clock->modify('+2 hours');

        ($this->handler)($this->message(expiresAt: '2026-11-24T11:00:00+00:00'));

        self::assertSame([], $this->pushService->sent);
        self::assertStringContainsString('expired', (string) $this->deliveries->byNotificationAndDevice(self::NOTIFICATION, self::DEVICE)?->error());
    }

    private function message(string $expiresAt = '2026-11-24T11:00:00+00:00'): DeliverToDevice
    {
        return new DeliverToDevice(
            clientAppId: ClientAppId::generate()->toString(),
            notificationId: self::NOTIFICATION,
            subscriptionId: self::DEVICE,
            payload: '{"title":"Hi"}',
            ttlSeconds: 3600,
            urgency: 'normal',
            topic: 'order-42',
            expiresAt: $expiresAt,
        );
    }
}
