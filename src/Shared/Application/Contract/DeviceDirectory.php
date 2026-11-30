<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

/**
 * Published contract of the Subscription module. Notification and Delivery depend on this
 * interface, never on Subscription internals (enforced by deptrac.modules.yaml).
 */
interface DeviceDirectory
{
    /** @return list<Device> active devices only */
    public function activeDevicesOf(ClientAppId $clientAppId, UserId $userId): array;

    /** Returns inactive devices too, so callers can tell "revoked" from "unknown". */
    public function find(ClientAppId $clientAppId, string $subscriptionId): ?Device;
}
