<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\CommandBus;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerCommandBus implements CommandBus
{
    use UnwrapsHandlerResult;

    public function __construct(private MessageBusInterface $commandBus)
    {
    }

    public function dispatch(object $command): mixed
    {
        return $this->dispatchAndUnwrap($this->commandBus, $command);
    }
}
