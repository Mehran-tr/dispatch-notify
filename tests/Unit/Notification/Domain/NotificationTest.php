<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\Domain;

use App\Notification\Domain\Content;
use App\Notification\Domain\Exception\NotificationNotCancellable;
use App\Notification\Domain\Notification;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationStatus;
use App\Notification\Domain\Urgency;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\TestCase;

final class NotificationTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-11-24 10:00:00+00:00');
    }

    public function testStartsAcceptedAndExpiresAfterTtl(): void
    {
        $n = $this->notification(ttl: 600);

        self::assertSame(NotificationStatus::Accepted, $n->status());
        self::assertEquals($this->now->modify('+600 seconds'), $n->expiresAt());
    }

    public function testDispatchIsRecordedOnlyOnce(): void
    {
        $n = $this->notification();

        self::assertTrue($n->markDispatched(2, $this->now));
        self::assertFalse($n->markDispatched(5, $this->now->modify('+1 minute')));
        self::assertSame(2, $n->deviceCount());
        self::assertEquals($this->now, $n->dispatchedAt());
    }

    public function testPushPayloadCarriesIdTypeAndContent(): void
    {
        $n = $this->notification();
        $payload = json_decode($n->pushPayload(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($payload);
        self::assertSame($n->id()->toString(), $payload['id']);
        self::assertSame('order.shipped', $payload['type']);
        self::assertSame('Your order is on its way', $payload['title']);
        self::assertSame('/orders/42', $payload['url']);
    }

    public function testFutureSendAtSchedulesAndMovesTheExpiry(): void
    {
        $sendAt = $this->now->modify('+2 hours');
        $n = $this->notification(ttl: 600, sendAt: $sendAt);

        self::assertSame(NotificationStatus::Scheduled, $n->status());
        self::assertEquals($sendAt, $n->notBefore());
        self::assertEquals($sendAt->modify('+600 seconds'), $n->expiresAt());
    }

    public function testPastSendAtMeansNow(): void
    {
        self::assertSame(NotificationStatus::Accepted, $this->notification(sendAt: $this->now->modify('-1 minute'))->status());
    }

    public function testCannotScheduleMoreThan30DaysAhead(): void
    {
        $this->expectException(InvalidValue::class);
        $this->notification(sendAt: $this->now->modify('+31 days'));
    }

    public function testPendingNotificationCanBeCancelledOnlyBeforeFanOut(): void
    {
        $scheduled = $this->notification(sendAt: $this->now->modify('+1 hour'));
        $scheduled->cancel($this->now);
        $scheduled->cancel($this->now); // idempotent
        self::assertSame(NotificationStatus::Cancelled, $scheduled->status());
        self::assertFalse($scheduled->markDispatched(1, $this->now), 'a cancelled notification never goes out');

        $sent = $this->notification();
        $sent->markDispatched(1, $this->now);
        $this->expectException(NotificationNotCancellable::class);
        $sent->cancel($this->now);
    }

    public function testDeferredNotificationKeepsItsQuietHoursEnd(): void
    {
        $n = $this->notification();
        $n->defer($this->now->modify('+8 hours'));

        self::assertSame(NotificationStatus::Deferred, $n->status());
        self::assertEquals($this->now->modify('+8 hours'), $n->notBefore());
        self::assertTrue($n->markDispatched(1, $this->now->modify('+8 hours')));
        self::assertNull($n->deferredUntil());
    }

    public function testRejectsInvalidType(): void
    {
        $this->expectException(InvalidValue::class);
        $this->notification(type: 'Order Shipped!');
    }

    public function testRejectsTtlBeyondFourWeeks(): void
    {
        $this->expectException(InvalidValue::class);
        $this->notification(ttl: Notification::MAX_TTL_SECONDS + 1);
    }

    public function testRejectsPayloadTooLargeForWebPush(): void
    {
        $data = [];
        for ($i = 0; $i < Content::DATA_MAX_KEYS; ++$i) {
            $data['k'.$i] = str_repeat('x', 200);
        }

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('payload exceeds');
        $this->notification(content: Content::create('t', 'b', null, null, $data));
    }

    private function notification(string $type = 'order.shipped', int $ttl = 3600, ?Content $content = null, ?\DateTimeImmutable $sendAt = null): Notification
    {
        return Notification::accept(
            NotificationId::generate(),
            ClientAppId::generate(),
            UserId::fromString('user-42'),
            $type,
            $content ?? Content::create('Your order is on its way', 'Arrives today', '/orders/42', 'order-42'),
            $ttl,
            Urgency::Normal,
            null,
            str_repeat('a', 64),
            $this->now,
            sendAt: $sendAt,
        );
    }
}
