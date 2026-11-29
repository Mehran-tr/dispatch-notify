<?php

declare(strict_types=1);

namespace App\Subscription\Domain;

/**
 * Where a channel delivers to: a Web Push endpoint + keys, an FCM registration token, etc.
 * Each implementation validates its own format, so an invalid address can never be stored.
 */
interface PushAddress
{
    public function channel(): Channel;

    /** The endpoint URL or device token. */
    public function value(): string;

    /**
     * Channel-specific secrets needed to send (e.g. Web Push encryption keys).
     *
     * @return array<string, string>|null
     */
    public function credentials(): ?array;

    /**
     * Stable, fixed-length identity of this address. Endpoints can be ~1 KB long, so uniqueness
     * is enforced on this hash instead of on the raw value.
     */
    public function fingerprint(): string;
}
