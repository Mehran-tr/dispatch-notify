<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Application;

use App\Delivery\Application\ChannelSenderRegistry;
use App\Delivery\Application\DeliverToDevice\DeliverToDeviceHandler;
use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryStatus;
use App\Delivery\Domain\FailureKind;
use App\Delivery\Domain\RetryPolicy;
use App\Delivery\Infrastructure\Channel\WebPush\WebPushSender;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Application\Message\DeviceUnreachable;
use App\Tests\Support\FakeWebPushGateway;
use App\Tests\Support\InlineTransactionManager;
use App\Tests\Support\InMemoryDeliveryRepository;
use App\Tests\Support\SpyMessagePublisher;
use App\Tests\Support\SpyMetrics;
use App\Tests\Support\StubDeviceDirectory;
use App\Tests\Support\StubVapidKeyProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class DeliverToDeviceHandlerTest extends TestCase
{
    private const string DEVICE = '0192f0c1-0000-7000-8000-000000000001';
    private const string NOTIFICATION = '0192f0c1-0000-7000-8000-0000000000aa';
    private const string CLIENT_APP = '0192f0c1-0000-7000-8000-00000000c11e';

    private InMemoryDeliveryRepository $deliveries;
    private StubDeviceDirectory $devices;
    private FakeWebPushGateway $pushService;
    private SpyMessagePublisher $publisher;
    private MockClock $clock;
    private SpyMetrics $metrics;
    private DeliverToDeviceHandler $handler;

    protected function setUp(): void
    {
        $this->deliveries = new InMemoryDeliveryRepository();
        $this->devices = new StubDeviceDirectory();
        $this->pushService = new FakeWebPushGateway();
        $this->publisher = new SpyMessagePublisher();
        $this->clock = new MockClock('2026-11-24 10:00:00');
        $this->handler = new DeliverToDeviceHandler(
            $this->deliveries,
            $this->devices,
            new ChannelSenderRegistry([new WebPushSender($this->pushService, new StubVapidKeyProvider())]),
            new InlineTransactionManager(),
            $this->publisher,
            new RetryPolicy(maxAttempts: 3, baseDelaySeconds: 2, maxDelaySeconds: 60, random: static fn (int $max): int => $max),
            $this->metrics = new SpyMetrics(),
            $this->clock,
            new NullLogger(),
        );
    }

    public function testSendsAndRecordsSuccess(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE));

        ($this->handler)($this->message());

        $delivery = $this->delivery();
        self::assertSame(DeliveryStatus::Sent, $delivery->status());
        self::assertSame(201, $delivery->providerStatus());
        self::assertCount(1, $this->pushService->sent);
        self::assertSame([], $this->publisher->published);
    }

    public function testBatchGoesToThePushServiceAsOneConcurrentBatch(): void
    {
        $devices = ['0192f0c1-0000-7000-8000-000000000011' => 'phone', '0192f0c1-0000-7000-8000-000000000012' => 'gone', '0192f0c1-0000-7000-8000-000000000013' => 'flaky'];
        foreach ($devices as $id => $endpoint) {
            $this->devices->add(StubDeviceDirectory::webPushDevice($id, $endpoint));
        }

        $this->handler->deliverAll(array_map(fn (string $id): DeliverToDevice => $this->message($id), array_keys($devices)));

        self::assertSame([3], $this->pushService->batches, 'one provider round-trip for the whole batch');
        self::assertSame(DeliveryStatus::Sent, $this->delivery('0192f0c1-0000-7000-8000-000000000011')->status());
        self::assertSame(FailureKind::Permanent, $this->delivery('0192f0c1-0000-7000-8000-000000000012')->failureKind());
        self::assertSame(DeliveryStatus::Retrying, $this->delivery('0192f0c1-0000-7000-8000-000000000013')->status());
        self::assertSame(1, $this->metrics->count('deliveries_total', ['channel' => 'web_push', 'outcome' => 'sent']));
        self::assertSame(1, $this->metrics->count('deliveries_total', ['channel' => 'web_push', 'outcome' => 'failed_permanent']));
        self::assertSame(1, $this->metrics->count('deliveries_total', ['channel' => 'web_push', 'outcome' => 'retry']));
        self::assertSame([3.0], $this->metrics->observations['delivery_batch_size'] ?? null);
    }

    public function testDuplicateInsideOneBatchIsSentOnce(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE));

        $this->handler->deliverAll([$this->message(), $this->message()]);

        self::assertCount(1, $this->pushService->sent);
        self::assertSame(1, $this->metrics->count('deliveries_total', ['channel' => 'web_push', 'outcome' => 'skipped']));
    }

    public function testBatchWithoutSendableDevicesNeverCallsTheProvider(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE, active: false));

        $this->handler->deliverAll([$this->message()]);

        self::assertSame([], $this->pushService->batches);
        self::assertSame(DeliveryStatus::Failed, $this->delivery()->status());
    }

    public function testDuplicateMessageIsSentOnlyOnce(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE));

        ($this->handler)($this->message());
        ($this->handler)($this->message());

        self::assertCount(1, $this->pushService->sent);
        self::assertSame(1, $this->deliveries->count());
    }

    public function testTransientFailureSchedulesTheNextAttemptWithBackoff(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE, 'flaky'));

        ($this->handler)($this->message());

        self::assertSame(DeliveryStatus::Retrying, $this->delivery()->status());
        $retries = $this->publisher->ofType(DeliverToDevice::class);
        self::assertCount(1, $retries);
        self::assertSame(2, $retries[0]->attempt);
        self::assertSame([2], $this->publisher->delays);
    }

    public function testRetryMessageRunsTheNextAttempt(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE, 'flaky'));
        ($this->handler)($this->message());

        ($this->handler)($this->publisher->ofType(DeliverToDevice::class)[0]);

        self::assertCount(2, $this->pushService->sent);
        self::assertSame(2, $this->delivery()->attempts());
        self::assertSame(3, $this->publisher->ofType(DeliverToDevice::class)[1]->attempt);
        self::assertSame([2, 4], $this->publisher->delays, 'exponential backoff');
    }

    public function testGivesUpAfterTheLastAttempt(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE, 'flaky'));

        ($this->handler)($this->message());
        while ([] !== ($retries = $this->publisher->ofType(DeliverToDevice::class))) {
            $this->publisher->published = $this->publisher->delays = [];
            ($this->handler)($retries[0]);
        }

        self::assertCount(3, $this->pushService->sent);
        self::assertSame(DeliveryStatus::Failed, $this->delivery()->status());
        self::assertSame(FailureKind::Transient, $this->delivery()->failureKind());
    }

    public function testGoneDeviceFailsPermanentlyAndIsReportedUnreachable(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE, 'gone'));

        ($this->handler)($this->message());

        self::assertSame(FailureKind::Permanent, $this->delivery()->failureKind());
        self::assertSame(410, $this->delivery()->providerStatus());
        $events = $this->publisher->ofType(DeviceUnreachable::class);
        self::assertCount(1, $events);
        self::assertSame(self::DEVICE, $events[0]->subscriptionId);
        self::assertSame([], $this->publisher->ofType(DeliverToDevice::class), 'no retry for a gone device');
    }

    public function testRevokedDeviceIsNotContacted(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE, active: false));

        ($this->handler)($this->message());

        self::assertSame([], $this->pushService->sent);
        self::assertSame(DeliveryStatus::Failed, $this->delivery()->status());
    }

    public function testExpiredMessageIsNotSent(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE));
        $this->clock->modify('+2 hours');

        ($this->handler)($this->message());

        self::assertSame([], $this->pushService->sent);
        self::assertStringContainsString('expired', (string) $this->delivery()->error());
    }

    public function testRetryForAnUnknownDeliveryIsIgnored(): void
    {
        $this->devices->add(StubDeviceDirectory::webPushDevice(self::DEVICE));

        ($this->handler)($this->message()->withAttempt(2));

        self::assertSame(0, $this->deliveries->count());
        self::assertSame([], $this->pushService->sent);
    }

    private function message(string $device = self::DEVICE): DeliverToDevice
    {
        return new DeliverToDevice(
            clientAppId: self::CLIENT_APP,
            notificationId: self::NOTIFICATION,
            subscriptionId: $device,
            payload: '{"title":"Hi"}',
            ttlSeconds: 3600,
            urgency: 'normal',
            topic: 'order-42',
            expiresAt: '2026-11-24T11:00:00+00:00',
        );
    }

    private function delivery(string $device = self::DEVICE): Delivery
    {
        $delivery = $this->deliveries->byNotificationAndDevice(self::NOTIFICATION, $device);
        self::assertNotNull($delivery);

        return $delivery;
    }
}
