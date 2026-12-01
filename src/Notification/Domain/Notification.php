<?php

declare(strict_types=1);

namespace App\Notification\Domain;

use App\Notification\Domain\Exception\NotificationNotCancellable;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\UserId;

/**
 * "Tell user X that Y happened": one request from a client app, independent of how many devices
 * the user has. Per-device outcomes are tracked by the Delivery module.
 *
 * Not final: Doctrine may need to proxy it.
 */
class Notification
{
    public const int DEFAULT_TTL_SECONDS = 86_400;
    /** RFC 8030 push services keep messages for at most 4 weeks. */
    public const int MAX_TTL_SECONDS = 2_419_200;
    /** How far ahead a notification may be scheduled. */
    public const int MAX_SCHEDULE_AHEAD_SECONDS = 30 * 86_400;
    public const int REASON_MAX_LENGTH = 300;

    private NotificationStatus $status;
    private ?\DateTimeImmutable $sendAt = null;
    private ?\DateTimeImmutable $deferredUntil = null;
    private ?string $suppressionReason = null;
    private ?int $deviceCount = null;
    private ?\DateTimeImmutable $dispatchedAt = null;
    private ?\DateTimeImmutable $closedAt = null;

    private function __construct(
        private NotificationId $id,
        private ClientAppId $clientAppId,
        private UserId $userId,
        private string $type,
        private Content $content,
        private int $ttlSeconds,
        private Urgency $urgency,
        private Category $category,
        private ?string $idempotencyKey,
        private string $requestFingerprint,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->status = NotificationStatus::Accepted;
    }

    public static function accept(
        NotificationId $id,
        ClientAppId $clientAppId,
        UserId $userId,
        string $type,
        Content $content,
        int $ttlSeconds,
        Urgency $urgency,
        ?IdempotencyKey $idempotencyKey,
        string $requestFingerprint,
        \DateTimeImmutable $now,
        Category $category = Category::Transactional,
        ?\DateTimeImmutable $sendAt = null,
    ): self {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_.\-]{0,63}$/', $type)) {
            throw InvalidValue::because('Type must be 1-64 lowercase characters, e.g. "order.shipped".');
        }
        if ($ttlSeconds < 0 || $ttlSeconds > self::MAX_TTL_SECONDS) {
            throw InvalidValue::because(\sprintf('TTL must be between 0 and %d seconds.', self::MAX_TTL_SECONDS));
        }

        $notification = new self($id, $clientAppId, $userId, $type, $content, $ttlSeconds, $urgency, $category, $idempotencyKey?->toString(), $requestFingerprint, $now);

        if (null !== $sendAt && $sendAt > $now) {
            if ($sendAt > $now->modify(\sprintf('+%d seconds', self::MAX_SCHEDULE_AHEAD_SECONDS))) {
                throw InvalidValue::because('sendAt may be at most 30 days in the future.');
            }
            $notification->sendAt = $sendAt;
            $notification->status = NotificationStatus::Scheduled;
        }

        if (\strlen($notification->pushPayload()) > Content::MAX_PAYLOAD_BYTES) {
            throw InvalidValue::because(\sprintf('Notification payload exceeds %d bytes; shorten the body or data.', Content::MAX_PAYLOAD_BYTES));
        }

        return $notification;
    }

    /**
     * Records that one delivery per device was queued. Returns false when this already happened:
     * fan-out messages are delivered at least once, so a redelivery must be a no-op.
     */
    public function markDispatched(int $deviceCount, \DateTimeImmutable $now): bool
    {
        if (!$this->isAwaitingFanOut()) {
            return false;
        }

        $this->status = NotificationStatus::Dispatched;
        $this->deviceCount = $deviceCount;
        $this->dispatchedAt = $now;
        $this->deferredUntil = null;

        return true;
    }

    /** Postponed by the recipient's quiet hours; the fan-out job comes back at $until. */
    public function defer(\DateTimeImmutable $until): void
    {
        if (!$this->isAwaitingFanOut()) {
            throw new \LogicException('Only a pending notification can be deferred.');
        }

        $this->status = NotificationStatus::Deferred;
        $this->deferredUntil = $until;
    }

    /** Not sent, on purpose: muted by the user, frequency cap reached, or it would expire while deferred. */
    public function suppress(string $reason, \DateTimeImmutable $now): void
    {
        if (!$this->isAwaitingFanOut()) {
            throw new \LogicException('Only a pending notification can be suppressed.');
        }

        $this->status = NotificationStatus::Suppressed;
        $this->suppressionReason = mb_substr($reason, 0, self::REASON_MAX_LENGTH);
        $this->closedAt = $now;
    }

    /** The client app withdrew it before it went out. Once fanned out, it is too late. */
    public function cancel(\DateTimeImmutable $now): void
    {
        if (NotificationStatus::Cancelled === $this->status) {
            return;
        }
        if (!$this->isAwaitingFanOut()) {
            throw NotificationNotCancellable::because($this->status);
        }

        $this->status = NotificationStatus::Cancelled;
        $this->closedAt = $now;
    }

    public function isAwaitingFanOut(): bool
    {
        return $this->status->isAwaitingFanOut();
    }

    /** When the notification may go out at the earliest (scheduled time or quiet-hours end). */
    public function notBefore(): \DateTimeImmutable
    {
        return $this->deferredUntil ?? $this->sendAt ?? $this->createdAt;
    }

    /** Same idempotency key + different request body is a client bug, not a retry. */
    public function matchesRequest(string $requestFingerprint): bool
    {
        return hash_equals($this->requestFingerprint, $requestFingerprint);
    }

    /** The JSON the device receives. The service worker contract is documented in client/public/sw.js. */
    public function pushPayload(): string
    {
        return json_encode(
            ['id' => $this->id->toString(), 'type' => $this->type] + $this->content->toArray(),
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE,
        );
    }

    /** TTL counts from the intended send time: a notification scheduled for tomorrow lives until tomorrow + TTL. */
    public function expiresAt(): \DateTimeImmutable
    {
        return ($this->sendAt ?? $this->createdAt)->modify(\sprintf('+%d seconds', $this->ttlSeconds));
    }

    public function id(): NotificationId
    {
        return $this->id;
    }

    public function clientAppId(): ClientAppId
    {
        return $this->clientAppId;
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function content(): Content
    {
        return $this->content;
    }

    public function ttlSeconds(): int
    {
        return $this->ttlSeconds;
    }

    public function urgency(): Urgency
    {
        return $this->urgency;
    }

    public function category(): Category
    {
        return $this->category;
    }

    public function idempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    public function status(): NotificationStatus
    {
        return $this->status;
    }

    public function deviceCount(): ?int
    {
        return $this->deviceCount;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function dispatchedAt(): ?\DateTimeImmutable
    {
        return $this->dispatchedAt;
    }

    public function sendAt(): ?\DateTimeImmutable
    {
        return $this->sendAt;
    }

    public function deferredUntil(): ?\DateTimeImmutable
    {
        return $this->deferredUntil;
    }

    public function suppressionReason(): ?string
    {
        return $this->suppressionReason;
    }

    public function closedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }
}
