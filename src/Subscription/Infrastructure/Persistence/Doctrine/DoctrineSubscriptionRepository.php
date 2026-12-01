<?php

declare(strict_types=1);

namespace App\Subscription\Infrastructure\Persistence\Doctrine;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use App\Subscription\Domain\PushAddress;
use App\Subscription\Domain\Subscription;
use App\Subscription\Domain\SubscriptionId;
use App\Subscription\Domain\SubscriptionRepository;
use App\Subscription\Domain\SubscriptionStatus;
use Doctrine\ORM\EntityManagerInterface;

/** Flushing is owned by the command bus transaction middleware, never by repositories. */
final readonly class DoctrineSubscriptionRepository implements SubscriptionRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function save(Subscription $subscription): void
    {
        $this->em->persist($subscription);
    }

    public function byId(ClientAppId $clientAppId, SubscriptionId $id): ?Subscription
    {
        return $this->em->getRepository(Subscription::class)->findOneBy([
            'id' => $id,
            'clientAppId' => $clientAppId,
        ]);
    }

    public function byAddress(ClientAppId $clientAppId, PushAddress $address): ?Subscription
    {
        // Hits uniq_subscriptions_app_fingerprint.
        return $this->em->getRepository(Subscription::class)->findOneBy([
            'clientAppId' => $clientAppId,
            'addressFingerprint' => $address->fingerprint(),
        ]);
    }

    public function activeOfUser(ClientAppId $clientAppId, UserId $userId): array
    {
        // Hits the partial index idx_subscriptions_active_user (WHERE status = 'active').
        /** @var list<Subscription> $result */
        $result = $this->em->createQueryBuilder()
            ->select('s')
            ->from(Subscription::class, 's')
            ->where('s.clientAppId = :clientAppId')
            ->andWhere('s.userId = :userId')
            ->andWhere('s.status = :status')
            ->orderBy('s.lastSeenAt', \SortDirection::Ascending)
            ->setParameter('clientAppId', $clientAppId->toString())
            ->setParameter('userId', $userId->toString())
            ->setParameter('status', SubscriptionStatus::Active->value)
            ->setMaxResults(Subscription::MAX_ACTIVE_PER_USER * 2)
            ->getQuery()
            ->getResult();

        return $result;
    }
}
