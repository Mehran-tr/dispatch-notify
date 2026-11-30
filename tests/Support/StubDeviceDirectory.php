<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Contract\Device;
use App\Shared\Application\Contract\DeviceDirectory;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

final class StubDeviceDirectory implements DeviceDirectory
{
    /** @var array<string, Device> */
    private array $devices = [];

    public function add(Device $device): self
    {
        $this->devices[$device->subscriptionId] = $device;

        return $this;
    }

    public static function webPushDevice(string $subscriptionId, string $endpointSuffix = 'abc', bool $active = true): Device
    {
        return new Device($subscriptionId, 'web_push', PushFixtures::endpoint($endpointSuffix), PushFixtures::keys(), $active);
    }

    public function activeDevicesOf(ClientAppId $clientAppId, UserId $userId): array
    {
        return array_values(array_filter($this->devices, static fn (Device $d): bool => $d->active));
    }

    public function find(ClientAppId $clientAppId, string $subscriptionId): ?Device
    {
        return $this->devices[$subscriptionId] ?? null;
    }
}
