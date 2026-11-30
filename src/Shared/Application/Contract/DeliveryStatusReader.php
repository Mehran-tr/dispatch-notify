<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

interface DeliveryStatusReader
{
    /** @return list<DeliveryStatus> */
    public function forNotification(string $notificationId): array;
}
