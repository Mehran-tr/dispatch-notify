<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Bus\MessagePublisher;

/**
 * Test-environment decorator. The sync:// transports run messages immediately and ignore delays,
 * which would turn "come back in 8 hours" into an instant (or endless) loop. Delayed messages
 * are therefore held here instead of dispatched, so functional tests can assert the waiting
 * state ("scheduled", "deferred", "retrying").
 */
final class HoldDelayedMessagesPublisher implements MessagePublisher
{
    /** @var list<array{message: object, delaySeconds: int}> */
    public array $held = [];

    public function __construct(private readonly MessagePublisher $inner)
    {
    }

    public function publish(object $message, int $delaySeconds = 0): void
    {
        if ($delaySeconds > 0) {
            $this->held[] = ['message' => $message, 'delaySeconds' => $delaySeconds];

            return;
        }

        $this->inner->publish($message);
    }
}
