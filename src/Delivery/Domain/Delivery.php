<?php

declare(strict_types=1);

namespace App\Delivery\Domain;

use App\Delivery\Domain\Channel\SendResult;
use App\Shared\Domain\ClientAppId;

/**
 * One notification on one device, across all its attempts.
 *
 * (notificationId, subscriptionId) is unique: the idempotency key that makes at-least-once
 * messaging safe. `attempts` + the message's attempt number tell a real retry from a stale
 * duplicate. `dueAt` is either the lease of an in-flight attempt or the time of the next retry;
 * the reaper uses it to recover work that a crashed worker or a lost message left behind.
 *
 * Not final: Doctrine may need to proxy it.
 */
class Delivery
{
    public const int ERROR_MAX_LENGTH = 500;
    /** Far above the provider HTTP timeout: an attempt older than this lost its worker. */
    public const int LEASE_SECONDS = 300;

    private DeliveryStatus $status;
    private int $attempts = 1;
    private ?int $providerStatus = null;
    private ?FailureKind $failureKind = null;
    private ?string $error = null;
    private \DateTimeImmutable $lastAttemptAt;
    private ?\DateTimeImmutable $dueAt;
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
        $this->lastAttemptAt = $createdAt;
        $this->dueAt = self::leaseFrom($createdAt);
    }

    /** First attempt. Creating the row is the claim that stops a duplicate message from sending twice. */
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

    /**
     * Starts retry number $attempt. Returns false for anything that is not exactly the next
     * scheduled attempt: a duplicate message, a stale reaper message, or a finished delivery.
     */
    public function beginAttempt(int $attempt, \DateTimeImmutable $now): bool
    {
        if (DeliveryStatus::Retrying !== $this->status || $attempt !== $this->attempts + 1) {
            return false;
        }

        $this->attempts = $attempt;
        $this->status = DeliveryStatus::Sending;
        $this->lastAttemptAt = $now;
        $this->dueAt = self::leaseFrom($now);

        return true;
    }

    /**
     * Applies the outcome of the current attempt.
     *
     * @return int|null seconds until the next attempt, when one was scheduled
     */
    public function record(SendResult $result, \DateTimeImmutable $now, RetryPolicy $policy, \DateTimeImmutable $expiresAt): ?int
    {
        if (DeliveryStatus::Sending !== $this->status) {
            throw new \LogicException(\sprintf('Cannot record a result for a delivery in status "%s".', $this->status->value));
        }

        $this->providerStatus = $result->providerStatus;

        if ($result->isSent()) {
            $this->status = DeliveryStatus::Sent;
            $this->sentAt = $now;
            $this->dueAt = null;
            $this->failureKind = null;
            $this->error = null;

            return null;
        }

        $reason = $result->reason ?? 'Unknown error';

        if (FailureKind::Transient !== $result->failure) {
            $this->fail(FailureKind::Permanent, $reason, $now);

            return null;
        }

        if (!$policy->canRetry($this->attempts)) {
            $this->fail(FailureKind::Transient, \sprintf('Gave up after %d attempts: %s', $this->attempts, $reason), $now);

            return null;
        }

        $delay = $policy->delayAfter($this->attempts, $result->retryAfterSeconds);
        $nextAttemptAt = $now->modify(\sprintf('+%d seconds', $delay));
        if ($nextAttemptAt > $expiresAt) {
            $this->fail(FailureKind::Transient, 'Notification would expire before the next retry: '.$reason, $now);

            return null;
        }

        $this->status = DeliveryStatus::Retrying;
        $this->failureKind = FailureKind::Transient;
        $this->error = self::truncate($reason);
        $this->dueAt = $nextAttemptAt;

        return $delay;
    }

    /** Ends the delivery without another attempt (device gone, notification deleted...). */
    public function fail(FailureKind $kind, string $reason, \DateTimeImmutable $now): void
    {
        $this->status = DeliveryStatus::Failed;
        $this->failureKind = $kind;
        $this->error = self::truncate($reason);
        $this->failedAt = $now;
        $this->dueAt = null;
    }

    /** The reaper re-sent an overdue retry: don't pick it up again until the new message had its chance. */
    public function deferRecovery(\DateTimeImmutable $now): void
    {
        if (DeliveryStatus::Retrying === $this->status) {
            $this->dueAt = self::leaseFrom($now);
        }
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

    public function lastAttemptAt(): \DateTimeImmutable
    {
        return $this->lastAttemptAt;
    }

    public function dueAt(): ?\DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function sentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function failedAt(): ?\DateTimeImmutable
    {
        return $this->failedAt;
    }

    private static function leaseFrom(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify(\sprintf('+%d seconds', self::LEASE_SECONDS));
    }

    private static function truncate(string $reason): string
    {
        return mb_substr($reason, 0, self::ERROR_MAX_LENGTH);
    }
}
