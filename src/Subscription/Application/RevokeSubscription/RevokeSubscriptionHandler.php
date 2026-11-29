<?php

declare(strict_types=1);

namespace App\Subscription\Application\RevokeSubscription;

use App\Shared\Application\Bus\CommandHandler;
use App\Shared\Domain\ClientAppId;
use App\Subscription\Domain\Exception\SubscriptionNotFound;
use App\Subscription\Domain\SubscriptionId;
use App\Subscription\Domain\SubscriptionRepository;
use Psr\Clock\ClockInterface;

final readonly class RevokeSubscriptionHandler implements CommandHandler
{
    public function __construct(
        private SubscriptionRepository $subscriptions,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(RevokeSubscription $command): void
    {
        $id = SubscriptionId::fromString($command->subscriptionId);
        $subscription = $this->subscriptions->byId(ClientAppId::fromString($command->clientAppId), $id)
            ?? throw SubscriptionNotFound::withId($id);

        $subscription->revoke($this->clock->now());
        $this->subscriptions->save($subscription);
    }
}
