<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use App\Subscription\Domain\PushAddress;
use App\Subscription\Domain\Subscription;
use App\Subscription\Domain\SubscriptionId;
use App\Subscription\Domain\SubscriptionRepository;

/** Test double honouring the same contract as the Doctrine adapter (tenant scoping, ordering). */
final class InMemorySubscriptionRepository implements SubscriptionRepository
{
    /** @var array<string, Subscription> */
    private array $items = [];

    public function save(Subscription $subscription): void
    {
        $this->items[$subscription->id()->toString()] = $subscription;
    }

    public function byId(ClientAppId $clientAppId, SubscriptionId $id): ?Subscription
    {
        $s = $this->items[$id->toString()] ?? null;

        return null !== $s && $s->clientAppId()->equals($clientAppId) ? $s : null;
    }

    public function byAddress(ClientAppId $clientAppId, PushAddress $address): ?Subscription
    {
        foreach ($this->items as $s) {
            if ($s->clientAppId()->equals($clientAppId) && $s->addressFingerprint() === $address->fingerprint()) {
                return $s;
            }
        }

        return null;
    }

    public function activeOfUser(ClientAppId $clientAppId, UserId $userId): array
    {
        $active = array_values(array_filter(
            $this->items,
            static fn (Subscription $s): bool => $s->isActive() && $s->clientAppId()->equals($clientAppId) && $s->userId()->equals($userId),
        ));
        usort($active, static fn (Subscription $a, Subscription $b): int => $a->lastSeenAt() <=> $b->lastSeenAt());

        return $active;
    }

    public function count(): int
    {
        return \count($this->items);
    }
}
