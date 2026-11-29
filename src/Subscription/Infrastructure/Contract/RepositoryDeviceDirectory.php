<?php

declare(strict_types=1);

namespace App\Subscription\Infrastructure\Contract;

use App\Shared\Application\Contract\Device;
use App\Shared\Application\Contract\DeviceDirectory;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\UserId;
use App\Subscription\Domain\Subscription;
use App\Subscription\Domain\SubscriptionId;
use App\Subscription\Domain\SubscriptionRepository;

/** Adapter publishing the Subscription module's data through the Shared DeviceDirectory contract. */
final readonly class RepositoryDeviceDirectory implements DeviceDirectory
{
    public function __construct(private SubscriptionRepository $subscriptions)
    {
    }

    public function activeDevicesOf(ClientAppId $clientAppId, UserId $userId): array
    {
        return array_map(self::toDevice(...), $this->subscriptions->activeOfUser($clientAppId, $userId));
    }

    public function find(ClientAppId $clientAppId, string $subscriptionId): ?Device
    {
        try {
            $subscription = $this->subscriptions->byId($clientAppId, SubscriptionId::fromString($subscriptionId));
        } catch (InvalidValue) {
            return null;
        }

        return null === $subscription ? null : self::toDevice($subscription);
    }

    private static function toDevice(Subscription $s): Device
    {
        return new Device($s->id()->toString(), $s->channel()->value, $s->address(), $s->credentials(), $s->isActive());
    }
}
