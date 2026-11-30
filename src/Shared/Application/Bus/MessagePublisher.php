<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Hands a message over for asynchronous processing. Which queue it lands on is configuration
 * (config/packages/messenger.yaml), not a concern of the caller.
 *
 * Delivery is at-least-once: every consumer must be idempotent.
 */
interface MessagePublisher
{
    /** @param int $delaySeconds 0 = as soon as possible; otherwise the broker holds the message back */
    public function publish(object $message, int $delaySeconds = 0): void;
}
