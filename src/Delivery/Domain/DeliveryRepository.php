<?php

declare(strict_types=1);

namespace App\Delivery\Domain;

interface DeliveryRepository
{
    public function save(Delivery $delivery): void;

    public function byNotificationAndDevice(string $notificationId, string $subscriptionId): ?Delivery;

    /** @return list<Delivery> oldest first */
    public function ofNotification(string $notificationId): array;
}
