<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryRepository;

final class InMemoryDeliveryRepository implements DeliveryRepository
{
    /** @var array<string, Delivery> */
    private array $items = [];

    public function save(Delivery $delivery): void
    {
        $this->items[$delivery->notificationId().'|'.$delivery->subscriptionId()] = $delivery;
    }

    public function byNotificationAndDevice(string $notificationId, string $subscriptionId): ?Delivery
    {
        return $this->items[$notificationId.'|'.$subscriptionId] ?? null;
    }

    public function ofNotification(string $notificationId): array
    {
        return array_values(array_filter($this->items, static fn (Delivery $d): bool => $d->notificationId() === $notificationId));
    }

    public function count(): int
    {
        return \count($this->items);
    }
}
