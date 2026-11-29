<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\MessagePublisher;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerMessagePublisher implements MessagePublisher
{
    public function __construct(private MessageBusInterface $asyncBus)
    {
    }

    public function publish(object $message): void
    {
        $this->asyncBus->dispatch($message);
    }
}
