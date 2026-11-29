<?php

declare(strict_types=1);

namespace App\Subscription\Application\RegisterSubscription;

use App\Shared\Application\Bus\CommandHandler;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use App\Subscription\Domain\PushAddressFactory;
use App\Subscription\Domain\Subscription;
use App\Subscription\Domain\SubscriptionId;
use App\Subscription\Domain\SubscriptionRepository;
use Psr\Clock\ClockInterface;

/**
 * Idempotent upsert: clients may call this on every app start / page load (the Push API
 * recommends re-syncing the subscription), so repeated calls must be cheap and safe.
 */
final readonly class RegisterSubscriptionHandler implements CommandHandler
{
    public function __construct(
        private SubscriptionRepository $subscriptions,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(RegisterSubscription $command): RegistrationResult
    {
        $clientAppId = ClientAppId::fromString($command->clientAppId);
        $userId = UserId::fromString($command->userId);
        $address = PushAddressFactory::create($command->channel, $command->address, $command->keys);
        $now = $this->clock->now();

        $existing = $this->subscriptions->byAddress($clientAppId, $address);
        if (null !== $existing) {
            $existing->renew($userId, $address, $command->userAgent, $now);
            $this->subscriptions->save($existing);

            return new RegistrationResult($existing->id()->toString(), created: false);
        }

        $this->enforceDeviceLimit($clientAppId, $userId, $now);

        $subscription = Subscription::register(SubscriptionId::generate(), $clientAppId, $userId, $address, $command->userAgent, $now);
        $this->subscriptions->save($subscription);

        return new RegistrationResult($subscription->id()->toString(), created: true);
    }

    /** At the limit, the least recently seen device is evicted rather than rejecting the new one. */
    private function enforceDeviceLimit(ClientAppId $clientAppId, UserId $userId, \DateTimeImmutable $now): void
    {
        $active = $this->subscriptions->activeOfUser($clientAppId, $userId);
        $excess = \count($active) - Subscription::MAX_ACTIVE_PER_USER + 1;

        foreach (\array_slice($active, 0, max(0, $excess)) as $stale) {
            $stale->revoke($now);
            $this->subscriptions->save($stale);
        }
    }
}
