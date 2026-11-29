<?php

declare(strict_types=1);

namespace App\Delivery\Domain\Channel;

use App\Delivery\Domain\FailureKind;

/**
 * Normalised provider response. Each channel adapter maps its own protocol (HTTP status codes,
 * FCM error enums...) onto these three outcomes, so the rest of the system stays channel-agnostic.
 */
final readonly class SendResult
{
    private function __construct(
        public ?FailureKind $failure,
        public ?int $providerStatus,
        public ?string $reason,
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

    public static function transientFailure(string $reason, ?int $providerStatus = null): self
    {
        return new self(FailureKind::Transient, $providerStatus, $reason);
    }

    public function isSent(): bool
    {
        return null === $this->failure;
    }
}
