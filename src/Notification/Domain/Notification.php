<?php

declare(strict_types=1);

namespace App\Notification\Domain;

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

    private NotificationStatus $status;
    private ?int $deviceCount = null;
    private ?\DateTimeImmutable $dispatchedAt = null;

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
    ): self {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_.\-]{0,63}$/', $type)) {
            throw InvalidValue::because('Type must be 1-64 lowercase characters, e.g. "order.shipped".');
        }
        if ($ttlSeconds < 0 || $ttlSeconds > self::MAX_TTL_SECONDS) {
            throw InvalidValue::because(\sprintf('TTL must be between 0 and %d seconds.', self::MAX_TTL_SECONDS));
        }

        $notification = new self($id, $clientAppId, $userId, $type, $content, $ttlSeconds, $urgency, $category, $idempotencyKey?->toString(), $requestFingerprint, $now);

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
        if (NotificationStatus::Dispatched === $this->status) {
            return false;
        }

        $this->status = NotificationStatus::Dispatched;
        $this->deviceCount = $deviceCount;
        $this->dispatchedAt = $now;

        return true;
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

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->createdAt->modify(\sprintf('+%d seconds', $this->ttlSeconds));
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
}
