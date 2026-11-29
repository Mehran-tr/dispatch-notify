<?php

declare(strict_types=1);

namespace App\Subscription\Domain;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

/**
 * Every lookup is scoped by ClientAppId: one tenant can never read or modify another's data,
 * and a foreign ID simply "does not exist" (no information leak).
 */
interface SubscriptionRepository
{
    public function save(Subscription $subscription): void;

    public function byId(ClientAppId $clientAppId, SubscriptionId $id): ?Subscription;

    public function byAddress(ClientAppId $clientAppId, PushAddress $address): ?Subscription;

    /**
     * Active subscriptions of a user, least recently seen first.
     *
     * @return list<Subscription>
     */
    public function activeOfUser(ClientAppId $clientAppId, UserId $userId): array;
}
