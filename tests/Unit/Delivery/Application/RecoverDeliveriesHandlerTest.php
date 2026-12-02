<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Application;

use App\Delivery\Application\RecoverDeliveries\RecoverDeliveries;
use App\Delivery\Application\RecoverDeliveries\RecoverDeliveriesHandler;
use App\Delivery\Domain\Channel\SendResult;
use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryId;
use App\Delivery\Domain\DeliveryStatus;
use App\Delivery\Domain\RetryPolicy;
use App\Shared\Application\Message\DeliverToDevice;
use App\Shared\Application\Metrics\NullMetrics;
use App\Shared\Domain\ClientAppId;
use App\Tests\Support\InMemoryDeliveryRepository;
use App\Tests\Support\SpyMessagePublisher;
use App\Tests\Support\StubNotificationRenderer;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class RecoverDeliveriesHandlerTest extends TestCase
{
    private const string NOTIFICATION = '0192f0c1-0000-7000-8000-0000000000aa';

    private InMemoryDeliveryRepository $deliveries;
    private StubNotificationRenderer $renderer;
    private SpyMessagePublisher $publisher;
    private MockClock $clock;
    private RetryPolicy $policy;
    private RecoverDeliveriesHandler $handler;

    protected function setUp(): void
    {
        $this->deliveries = new InMemoryDeliveryRepository();
        $this->renderer = (new StubNotificationRenderer())->add(StubNotificationRenderer::notification(self::NOTIFICATION));
        $this->publisher = new SpyMessagePublisher();
        $this->clock = new MockClock('2026-11-29 10:00:00');
        $this->policy = new RetryPolicy(maxAttempts: 5, random: static fn (int $max): int => $max);
        $this->handler = new RecoverDeliveriesHandler($this->deliveries, $this->renderer, $this->publisher, $this->policy, $this->clock, new NullLogger(), new NullMetrics());
    }

    public function testLostAttemptBecomesARetry(): void
    {
        $delivery = $this->claimed('0192f0c1-0000-7000-8000-000000000001');
        $this->clock->modify('+'.(Delivery::LEASE_SECONDS + 120).' seconds');

        $report = ($this->handler)(new RecoverDeliveries());

        self::assertSame(1, $report->lostAttempts);
        self::assertSame(DeliveryStatus::Retrying, $delivery->status());
        $messages = $this->publisher->ofType(DeliverToDevice::class);
        self::assertCount(1, $messages);
        self::assertSame(2, $messages[0]->attempt);
        self::assertGreaterThan(0, $this->publisher->delays[0]);
    }

    public function testOverdueRetryIsRepublishedOnce(): void
    {
        $delivery = $this->claimed('0192f0c1-0000-7000-8000-000000000001');
        $delivery->record(SendResult::transientFailure('503'), $this->clock->now(), $this->policy, $this->clock->now()->modify('+1 hour'));
        $this->clock->modify('+10 minutes');

        ($this->handler)(new RecoverDeliveries());
        ($this->handler)(new RecoverDeliveries());

        $messages = $this->publisher->ofType(DeliverToDevice::class);
        self::assertCount(1, $messages, 'deferRecovery() stops the next run from republishing');
        self::assertSame(2, $messages[0]->attempt);
    }

    public function testHealthyInFlightAttemptsAreLeftAlone(): void
    {
        $this->claimed('0192f0c1-0000-7000-8000-000000000001');
        $this->clock->modify('+30 seconds');

        $report = ($this->handler)(new RecoverDeliveries());

        self::assertSame(0, $report->total());
        self::assertSame([], $this->publisher->published);
    }

    public function testDeliveryOfADeletedNotificationIsFailed(): void
    {
        $delivery = Delivery::claim(DeliveryId::generate(), ClientAppId::generate(), '0192f0c1-0000-7000-8000-0000000000bb', '0192f0c1-0000-7000-8000-000000000001', 'web_push', $this->clock->now());
        $this->deliveries->save($delivery);
        $this->clock->modify('+1 hour');

        $report = ($this->handler)(new RecoverDeliveries());

        self::assertSame(1, $report->failed);
        self::assertSame(DeliveryStatus::Failed, $delivery->status());
    }

    private function claimed(string $subscriptionId): Delivery
    {
        $delivery = Delivery::claim(DeliveryId::generate(), ClientAppId::generate(), self::NOTIFICATION, $subscriptionId, 'web_push', $this->clock->now());
        $this->deliveries->save($delivery);

        return $delivery;
    }
}
