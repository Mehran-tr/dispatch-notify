<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryRepository;
use App\Delivery\Domain\DeliveryStatus;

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

    public function dueForRecovery(\DateTimeImmutable $dueBefore, int $limit): array
    {
        $due = array_values(array_filter(
            $this->items,
            static fn (Delivery $d): bool => \in_array($d->status(), [DeliveryStatus::Sending, DeliveryStatus::Retrying], true)
                && null !== $d->dueAt() && $d->dueAt() < $dueBefore,
        ));
        usort($due, static fn (Delivery $a, Delivery $b): int => $a->dueAt() <=> $b->dueAt());

        return \array_slice($due, 0, $limit);
    }

    public function count(): int
    {
        return \count($this->items);
    }
}
