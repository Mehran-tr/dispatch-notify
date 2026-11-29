<?php

declare(strict_types=1);

namespace App\Subscription\Domain;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

/**
 * One device/browser that can receive notifications for one user of one client app.
 *
 * Identity in the real world is the push address, not our ID: the same browser endpoint can be
 * re-registered (after a key rotation, or because another user logged in on the shared device),
 * so registration is an upsert keyed by (client app, address fingerprint).
 *
 * Not final: Doctrine may need to proxy it.
 */
class Subscription
{
    /** Upper bound per user: protects fan-out cost and storage from abusive/buggy clients. */
    public const int MAX_ACTIVE_PER_USER = 20;

    public const int USER_AGENT_MAX_LENGTH = 512;

    private string $address;
    private string $addressFingerprint;
    private Channel $channel;
    /** @var array<string, string>|null */
    private ?array $credentials;
    private ?string $userAgent;
    private SubscriptionStatus $status;
    private \DateTimeImmutable $lastSeenAt;
    private ?\DateTimeImmutable $revokedAt = null;

    private function __construct(
        private SubscriptionId $id,
        private ClientAppId $clientAppId,
        private UserId $userId,
        PushAddress $address,
        ?string $userAgent,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->applyAddress($address);
        $this->userAgent = self::normalizeUserAgent($userAgent);
        $this->status = SubscriptionStatus::Active;
        $this->lastSeenAt = $createdAt;
    }

    public static function register(
        SubscriptionId $id,
        ClientAppId $clientAppId,
        UserId $userId,
        PushAddress $address,
        ?string $userAgent,
        \DateTimeImmutable $now,
    ): self {
        return new self($id, $clientAppId, $userId, $address, $userAgent, $now);
    }

    /**
     * The same address was registered again. Re-activates it, takes over fresh credentials,
     * and moves it to whichever user is registering now (shared/handed-over devices).
     */
    public function renew(UserId $userId, PushAddress $address, ?string $userAgent, \DateTimeImmutable $now): void
    {
        if ($address->fingerprint() !== $this->addressFingerprint) {
            throw new \LogicException('renew() must be called with the same push address.');
        }

        $this->userId = $userId;
        $this->applyAddress($address);
        $this->userAgent = self::normalizeUserAgent($userAgent) ?? $this->userAgent;
        $this->status = SubscriptionStatus::Active;
        $this->lastSeenAt = $now;
        $this->revokedAt = null;
    }

    /** Idempotent: revoking an already revoked subscription is a no-op. */
    public function revoke(\DateTimeImmutable $now): void
    {
        if (SubscriptionStatus::Revoked === $this->status) {
            return;
        }

        $this->status = SubscriptionStatus::Revoked;
        $this->revokedAt = $now;
    }

    public function id(): SubscriptionId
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

    public function channel(): Channel
    {
        return $this->channel;
    }

    public function address(): string
    {
        return $this->address;
    }

    public function addressFingerprint(): string
    {
        return $this->addressFingerprint;
    }

    /** @return array<string, string>|null */
    public function credentials(): ?array
    {
        return $this->credentials;
    }

    public function userAgent(): ?string
    {
        return $this->userAgent;
    }

    public function status(): SubscriptionStatus
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return SubscriptionStatus::Active === $this->status;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function lastSeenAt(): \DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function revokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    private function applyAddress(PushAddress $address): void
    {
        $this->channel = $address->channel();
        $this->address = $address->value();
        $this->addressFingerprint = $address->fingerprint();
        $this->credentials = $address->credentials();
    }

    private static function normalizeUserAgent(?string $userAgent): ?string
    {
        $userAgent = null === $userAgent ? null : trim($userAgent);

        return null === $userAgent || '' === $userAgent ? null : mb_substr($userAgent, 0, self::USER_AGENT_MAX_LENGTH);
    }
}
