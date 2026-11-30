<?php

declare(strict_types=1);

namespace App\Notification\Infrastructure\Persistence\Doctrine;

use App\Notification\Domain\IdempotencyKey;
use App\Notification\Domain\Notification;
use App\Notification\Domain\NotificationId;
use App\Notification\Domain\NotificationRepository;
use App\Shared\Domain\ClientAppId;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineNotificationRepository implements NotificationRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function save(Notification $notification): void
    {
        $this->em->persist($notification);
    }

    public function byId(ClientAppId $clientAppId, NotificationId $id): ?Notification
    {
        $notification = $this->get($id);

        return null !== $notification && $notification->clientAppId()->equals($clientAppId) ? $notification : null;
    }

    public function get(NotificationId $id): ?Notification
    {
        // find() also sees entities persisted earlier in this unit of work (not yet flushed).
        return $this->em->find(Notification::class, $id);
    }

    public function byIdempotencyKey(ClientAppId $clientAppId, IdempotencyKey $key): ?Notification
    {
        // Hits uniq_notifications_app_idempotency_key.
        return $this->em->getRepository(Notification::class)->findOneBy([
            'clientAppId' => $clientAppId,
            'idempotencyKey' => $key->toString(),
        ]);
    }
}
