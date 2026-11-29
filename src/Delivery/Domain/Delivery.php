<?php

declare(strict_types=1);

namespace App\Delivery\Domain;

use App\Delivery\Domain\Channel\SendResult;
use App\Shared\Domain\ClientAppId;

/**
 * One notification on one device. (notificationId, subscriptionId) is unique: it is the
 * idempotency key that makes at-least-once message delivery safe.
 *
 * Not final: Doctrine may need to proxy it.
 */
class Delivery
{
    public const int ERROR_MAX_LENGTH = 500;

    private DeliveryStatus $status;
    private int $attempts = 1;
    private ?int $providerStatus = null;
    private ?FailureKind $failureKind = null;
    private ?string $error = null;
    private ?\DateTimeImmutable $sentAt = null;
    private ?\DateTimeImmutable $failedAt = null;

    private function __construct(
        private DeliveryId $id,
        private ClientAppId $clientAppId,
        private string $notificationId,
        private string $subscriptionId,
        private string $channel,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->status = DeliveryStatus::Sending;
    }

    /** Creates the row in "sending" state: this claim is what stops a duplicate message from sending twice. */
    public static function claim(
        DeliveryId $id,
        ClientAppId $clientAppId,
        string $notificationId,
        string $subscriptionId,
        string $channel,
        \DateTimeImmutable $now,
    ): self {
        return new self($id, $clientAppId, $notificationId, $subscriptionId, $channel, $now);
    }

    public function record(SendResult $result, \DateTimeImmutable $now): void
    {
        $this->providerStatus = $result->providerStatus;

        if ($result->isSent()) {
            $this->status = DeliveryStatus::Sent;
            $this->sentAt = $now;

            return;
        }

        $this->fail($result->failure ?? FailureKind::Permanent, $result->reason ?? 'Unknown error', $now);
    }

    public function fail(FailureKind $kind, string $reason, \DateTimeImmutable $now): void
    {
        $this->status = DeliveryStatus::Failed;
        $this->failureKind = $kind;
        $this->error = mb_substr($reason, 0, self::ERROR_MAX_LENGTH);
        $this->failedAt = $now;
    }

    public function id(): DeliveryId
    {
        return $this->id;
    }

    public function clientAppId(): ClientAppId
    {
        return $this->clientAppId;
    }

    public function notificationId(): string
    {
        return $this->notificationId;
    }

    public function subscriptionId(): string
    {
        return $this->subscriptionId;
    }

    public function channel(): string
    {
        return $this->channel;
    }

    public function status(): DeliveryStatus
    {
        return $this->status;
    }

    public function attempts(): int
    {
        return $this->attempts;
    }

    public function providerStatus(): ?int
    {
        return $this->providerStatus;
    }

    public function failureKind(): ?FailureKind
    {
        return $this->failureKind;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function sentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function failedAt(): ?\DateTimeImmutable
    {
        return $this->failedAt;
    }
}
