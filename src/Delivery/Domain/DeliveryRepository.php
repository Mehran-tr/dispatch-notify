<?php

declare(strict_types=1);

namespace App\Delivery\Domain;

interface DeliveryRepository
{
    public function save(Delivery $delivery): void;

    public function byNotificationAndDevice(string $notificationId, string $subscriptionId): ?Delivery;

    /** @return list<Delivery> oldest first */
    public function ofNotification(string $notificationId): array;

    /**
     * Unfinished deliveries whose lease or scheduled retry is older than $dueBefore:
     * evidence of a crashed worker or a lost retry message.
     *
     * @return list<Delivery>
     */
    public function dueForRecovery(\DateTimeImmutable $dueBefore, int $limit): array;
}
