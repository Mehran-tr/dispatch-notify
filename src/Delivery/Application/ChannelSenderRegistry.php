<?php

declare(strict_types=1);

namespace App\Delivery\Application;

use App\Delivery\Domain\Channel\ChannelSender;

/** Picks the adapter for a channel. Receives every tagged ChannelSender (config/services.yaml). */
final readonly class ChannelSenderRegistry
{
    /** @param iterable<ChannelSender> $senders */
    public function __construct(private iterable $senders)
    {
    }

    public function for(string $channel): ?ChannelSender
    {
        foreach ($this->senders as $sender) {
            if ($sender->supports($channel)) {
                return $sender;
            }
        }

        return null;
    }
}
