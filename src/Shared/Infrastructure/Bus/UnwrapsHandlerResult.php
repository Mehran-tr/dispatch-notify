<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Messenger wraps handler exceptions in HandlerFailedException. Callers of our buses should
 * see the original (domain) exception, so we unwrap it here and nowhere else.
 */
trait UnwrapsHandlerResult
{
    private function dispatchAndUnwrap(MessageBusInterface $bus, object $message): mixed
    {
        try {
            $envelope = $bus->dispatch($message);
        } catch (HandlerFailedException $e) {
            $wrapped = $e->getWrappedExceptions();
            throw [] === $wrapped ? $e : reset($wrapped);
        }

        return $envelope->last(HandledStamp::class)?->getResult();
    }
}
