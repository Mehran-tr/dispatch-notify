<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\Application;

use App\Notification\Application\FanOut\FanOutNotification;
use App\Notification\Application\SendNotification\SendNotification;
use App\Notification\Application\SendNotification\SendNotificationHandler;
use App\Notification\Domain\Exception\IdempotencyKeyReused;
use App\Notification\Domain\NotificationId;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Tests\Support\InMemoryNotificationRepository;
use App\Tests\Support\SpyMessagePublisher;
use App\Tests\Support\SpyMetrics;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class SendNotificationHandlerTest extends TestCase
{
    private InMemoryNotificationRepository $notifications;
    private SpyMessagePublisher $publisher;
    private SendNotificationHandler $handler;
    private SpyMetrics $metrics;
    private string $clientAppId;

    protected function setUp(): void
    {
        $this->notifications = new InMemoryNotificationRepository();
        $this->publisher = new SpyMessagePublisher();
        $this->handler = new SendNotificationHandler($this->notifications, $this->publisher, new MockClock('2026-11-24 10:00:00'), $this->metrics = new SpyMetrics());
        $this->clientAppId = ClientAppId::generate()->toString();
    }

    public function testStoresNotificationAndQueuesFanOut(): void
    {
        $accepted = ($this->handler)($this->command());

        self::assertFalse($accepted->replayed);
        self::assertSame(1, $this->notifications->count());
        self::assertSame(1, $this->metrics->count('notifications_accepted_total', ['category' => 'transactional']));
        $fanOuts = $this->publisher->ofType(FanOutNotification::class);
        self::assertCount(1, $fanOuts);
        self::assertSame($accepted->notificationId, $fanOuts[0]->notificationId);
    }

    public function testSameIdempotencyKeyAndBodyReplaysWithoutSendingAgain(): void
    {
        $first = ($this->handler)($this->command(key: 'order-42-shipped'));
        $second = ($this->handler)($this->command(key: 'order-42-shipped'));

        self::assertTrue($second->replayed);
        self::assertSame($first->notificationId, $second->notificationId);
        self::assertSame(1, $this->notifications->count());
        self::assertCount(1, $this->publisher->published);
    }

    public function testDefaultsAreAppliedBeforeComparingRequests(): void
    {
        $first = ($this->handler)($this->command(key: 'k1'));
        $second = ($this->handler)($this->command(key: 'k1', ttl: 86_400, urgency: 'normal'));

        self::assertTrue($second->replayed);
        self::assertSame($first->notificationId, $second->notificationId);
    }

    public function testSameIdempotencyKeyWithDifferentBodyIsRejected(): void
    {
        ($this->handler)($this->command(key: 'order-42-shipped'));

        $this->expectException(IdempotencyKeyReused::class);
        ($this->handler)($this->command(key: 'order-42-shipped', title: 'Something else'));
    }

    public function testIdempotencyKeysAreScopedPerClientApp(): void
    {
        ($this->handler)($this->command(key: 'shared-key'));
        $other = ($this->handler)($this->command(key: 'shared-key', clientAppId: ClientAppId::generate()->toString()));

        self::assertFalse($other->replayed);
        self::assertSame(2, $this->notifications->count());
    }

    public function testDefaultsToTheTransactionalLane(): void
    {
        $accepted = ($this->handler)($this->command());

        self::assertSame('transactional', $this->notifications->get(NotificationId::fromString($accepted->notificationId))?->category()->value);
    }

    public function testChangingTheCategoryIsADifferentRequest(): void
    {
        ($this->handler)($this->command(key: 'k1'));

        $this->expectException(IdempotencyKeyReused::class);
        ($this->handler)($this->command(key: 'k1', category: 'bulk'));
    }

    public function testScheduledNotificationWaitsInTheOutbox(): void
    {
        $accepted = ($this->handler)($this->command(sendAt: '2026-11-24T12:00:00+00:00'));

        self::assertSame('scheduled', $this->notifications->get(NotificationId::fromString($accepted->notificationId))?->status()->value);
        self::assertSame([7200], $this->publisher->delays);
    }

    public function testRejectsMalformedSendAt(): void
    {
        $this->expectException(InvalidValue::class);
        ($this->handler)($this->command(sendAt: 'tomorrow at nine'));
    }

    public function testRejectsUnknownUrgency(): void
    {
        $this->expectException(InvalidValue::class);
        ($this->handler)($this->command(urgency: 'asap'));
    }

    private function command(?string $key = null, string $title = 'Your order is on its way', ?int $ttl = null, ?string $urgency = null, ?string $clientAppId = null, ?string $category = null, ?string $sendAt = null): SendNotification
    {
        return new SendNotification(
            clientAppId: $clientAppId ?? $this->clientAppId,
            userId: 'user-42',
            type: 'order.shipped',
            title: $title,
            body: 'Arrives today',
            url: '/orders/42',
            tag: 'order-42',
            data: ['orderId' => 42],
            ttlSeconds: $ttl,
            urgency: $urgency,
            idempotencyKey: $key,
            category: $category,
            sendAt: $sendAt,
        );
    }
}
