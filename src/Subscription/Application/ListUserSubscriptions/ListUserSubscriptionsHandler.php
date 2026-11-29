<?php

declare(strict_types=1);

namespace App\Subscription\Application\ListUserSubscriptions;

use App\Shared\Application\Bus\QueryHandler;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use App\Subscription\Domain\SubscriptionRepository;

final readonly class ListUserSubscriptionsHandler implements QueryHandler
{
    public function __construct(private SubscriptionRepository $subscriptions)
    {
    }

    /** @return list<SubscriptionView> */
    public function __invoke(ListUserSubscriptions $query): array
    {
        $subscriptions = $this->subscriptions->activeOfUser(
            ClientAppId::fromString($query->clientAppId),
            UserId::fromString($query->userId),
        );

        return array_map(SubscriptionView::fromSubscription(...), $subscriptions);
    }
}
