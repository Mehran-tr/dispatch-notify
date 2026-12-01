<?php

declare(strict_types=1);

namespace App\Preference\Infrastructure\Persistence\Doctrine;

use App\Preference\Domain\UserPreferences;
use App\Preference\Domain\UserPreferencesRepository;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineUserPreferencesRepository implements UserPreferencesRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function save(UserPreferences $preferences): void
    {
        $this->em->persist($preferences);
    }

    public function ofUser(ClientAppId $clientAppId, UserId $userId): ?UserPreferences
    {
        // Hits uniq_user_preferences_app_user. Called once per fan-out.
        return $this->em->getRepository(UserPreferences::class)->findOneBy(['clientAppId' => $clientAppId, 'userId' => $userId]);
    }
}
