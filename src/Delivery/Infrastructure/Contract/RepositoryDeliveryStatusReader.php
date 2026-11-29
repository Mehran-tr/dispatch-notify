<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Contract;

use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryRepository;
use App\Shared\Application\Contract\DeliveryStatus;
use App\Shared\Application\Contract\DeliveryStatusReader;

/** Publishes delivery outcomes through the Shared contract. */
final readonly class RepositoryDeliveryStatusReader implements DeliveryStatusReader
{
    public function __construct(private DeliveryRepository $deliveries)
    {
    }

    public function forNotification(string $notificationId): array
    {
        return array_map(
            static fn (Delivery $d): DeliveryStatus => new DeliveryStatus(
                $d->subscriptionId(),
                $d->channel(),
                $d->status()->value,
                $d->attempts(),
                $d->providerStatus(),
                $d->failureKind()?->value,
                $d->error(),
                $d->sentAt()?->format(\DATE_ATOM),
            ),
            $this->deliveries->ofNotification($notificationId),
        );
    }
}
