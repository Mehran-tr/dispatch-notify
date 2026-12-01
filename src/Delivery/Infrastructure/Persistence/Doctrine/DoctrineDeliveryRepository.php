<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Persistence\Doctrine;

use App\Delivery\Domain\Delivery;
use App\Delivery\Domain\DeliveryRepository;
use App\Delivery\Domain\DeliveryStatus;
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
        // Hits uniq_deliveries_notification_subscription; notification_id is also the partition key,
        // so PostgreSQL only looks inside one monthly partition.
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

    public function dueForRecovery(\DateTimeImmutable $dueBefore, int $limit): array
    {
        // Hits the partial index idx_deliveries_recovery (WHERE status IN ('sending', 'retrying')).
        /** @var list<Delivery> $result */
        $result = $this->em->createQueryBuilder()
            ->select('d')
            ->from(Delivery::class, 'd')
            ->where('d.status IN (:statuses)')
            ->andWhere('d.dueAt < :dueBefore')
            ->orderBy('d.dueAt', \SortDirection::Ascending)
            ->setParameter('statuses', [DeliveryStatus::Sending->value, DeliveryStatus::Retrying->value])
            ->setParameter('dueBefore', $dueBefore, 'datetimetz_immutable')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $result;
    }
}
