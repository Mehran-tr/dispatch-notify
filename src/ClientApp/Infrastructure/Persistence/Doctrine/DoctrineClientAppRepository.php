<?php

declare(strict_types=1);

namespace App\ClientApp\Infrastructure\Persistence\Doctrine;

use App\ClientApp\Domain\ClientApp;
use App\ClientApp\Domain\ClientAppRepository;
use App\Shared\Domain\ClientAppId;
use Doctrine\ORM\EntityManagerInterface;

/** Flushing is owned by the command bus transaction middleware, never by repositories. */
final readonly class DoctrineClientAppRepository implements ClientAppRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function save(ClientApp $clientApp): void
    {
        $this->em->persist($clientApp);
    }

    public function byId(ClientAppId $id): ?ClientApp
    {
        return $this->em->find(ClientApp::class, $id);
    }

    public function byApiKeyHash(string $apiKeyHash): ?ClientApp
    {
        return $this->em->getRepository(ClientApp::class)->findOneBy(['apiKeyHash' => $apiKeyHash]);
    }
}
