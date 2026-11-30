<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\MessagePublisher;
use App\Shared\Application\Message\DeliverToDevice;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

final readonly class MessengerMessagePublisher implements MessagePublisher
{
    /** Overrides the default routing (`deliveries`) so campaigns never delay transactional traffic. */
    public const string BULK_DELIVERY_TRANSPORT = 'deliveries_bulk';

    public function __construct(private MessageBusInterface $asyncBus)
    {
    }

    public function publish(object $message, int $delaySeconds = 0): void
    {
        /** @var list<StampInterface> $stamps */
        $stamps = [];

        if ($delaySeconds > 0) {
            $stamps[] = new DelayStamp($delaySeconds * 1000);
        }

        if ($message instanceof DeliverToDevice && $message->isBulk()) {
            $stamps[] = new TransportNamesStamp([self::BULK_DELIVERY_TRANSPORT]);
        }

        $this->asyncBus->dispatch($message, $stamps);
    }
}
