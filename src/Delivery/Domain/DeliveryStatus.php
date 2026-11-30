<?php

declare(strict_types=1);

namespace App\Delivery\Domain;

/**
 *   sending ──► sent
 *      │  ▲
 *      ▼  │ (next attempt begins)
 *   retrying ──► failed (gave up / expired)
 *      sending ──► failed (permanent error).
 */
enum DeliveryStatus: string
{
    /** An attempt is in flight. The row holds a lease (due_at); if it expires, the reaper recovers it. */
    case Sending = 'sending';
    /** Last attempt failed transiently; the next one is scheduled for due_at. */
    case Retrying = 'retrying';
    /** The push service accepted the message (it then delivers to the device on its own schedule). */
    case Sent = 'sent';
    case Failed = 'failed';

    public function isFinal(): bool
    {
        return self::Sent === $this || self::Failed === $this;
    }
}
