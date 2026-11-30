<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Notification\Domain\IdempotencyKey;
use App\Notification\Domain\Notification;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationRepository;
use App\Shared\Domain\ClientAppId;

final class InMemoryNotificationRepository implements NotificationRepository
{
    /** @var array<string, Notification> */
    private array $items = [];

    public function save(Notification $notification): void
    {
        $this->items[$notification->id()->toString()] = $notification;
    }

    public function byId(ClientAppId $clientAppId, NotificationId $id): ?Notification
    {
        $n = $this->get($id);

        return null !== $n && $n->clientAppId()->equals($clientAppId) ? $n : null;
    }

    public function get(NotificationId $id): ?Notification
    {
        return $this->items[$id->toString()] ?? null;
    }

    public function byIdempotencyKey(ClientAppId $clientAppId, IdempotencyKey $key): ?Notification
    {
        foreach ($this->items as $n) {
            if ($n->clientAppId()->equals($clientAppId) && $n->idempotencyKey() === $key->toString()) {
                return $n;
            }
        }

        return null;
    }

    public function count(): int
    {
        return \count($this->items);
    }
}
