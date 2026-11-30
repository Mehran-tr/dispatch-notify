<?php

declare(strict_types=1);

namespace App\Delivery\Domain\Channel;

use App\Delivery\Domain\FailureKind;

/**
 * Normalised provider response. Each channel adapter maps its own protocol (HTTP status codes,
 * FCM error enums...) onto these outcomes, so the rest of the system stays channel-agnostic.
 */
final readonly class SendResult
{
    private function __construct(
        public ?FailureKind $failure,
        public ?int $providerStatus,
        public ?string $reason,
        /** Provider asked us to wait at least this long (Retry-After) */
        public ?int $retryAfterSeconds = null,
        /** The device will never accept messages again: its subscription must be deactivated */
        public bool $deviceGone = false,
    ) {
    }

    public static function sent(?int $providerStatus = null): self
    {
        return new self(null, $providerStatus, null);
    }

    public static function permanentFailure(string $reason, ?int $providerStatus = null): self
    {
        return new self(FailureKind::Permanent, $providerStatus, $reason);
    }

    public static function transientFailure(string $reason, ?int $providerStatus = null, ?int $retryAfterSeconds = null): self
    {
        return new self(FailureKind::Transient, $providerStatus, $reason, $retryAfterSeconds);
    }

    public static function deviceGone(string $reason, ?int $providerStatus = null): self
    {
        return new self(FailureKind::Permanent, $providerStatus, $reason, deviceGone: true);
    }

    public function isSent(): bool
    {
        return null === $this->failure;
    }
}
