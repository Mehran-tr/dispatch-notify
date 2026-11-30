<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Persistence\Doctrine;

use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineDeliveryRepository implements DeliveryRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function save(Delivery $delivery): void
    {
        $this->em->persist($delivery);
    }

    public function byNotificationAndDevice(string $notificationId, string $subscriptionId): ?Delivery
    {
        // Hits uniq_deliveries_notification_subscription.
        return $this->em->getRepository(Delivery::class)->findOneBy([
            'notificationId' => $notificationId,
            'subscriptionId' => $subscriptionId,
        ]);
    }

    public function ofNotification(string $notificationId): array
    {
        /** @var list<Delivery> $result */
        $result = $this->em->getRepository(Delivery::class)->findBy(['notificationId' => $notificationId], ['createdAt' => 'ASC']);

        return $result;
    }
}
