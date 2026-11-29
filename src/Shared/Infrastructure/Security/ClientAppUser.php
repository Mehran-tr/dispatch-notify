<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\ClientAppId;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The authenticated principal on /v1 routes: a client application, not a human.
 * Controllers receive it via #[CurrentUser] and pass its ClientAppId down as the tenant.
 */
final readonly class ClientAppUser implements UserInterface
{
    public const string ROLE = 'ROLE_CLIENT_APP';

    public function __construct(
        public ClientAppId $clientAppId,
        public string $name,
    ) {
    }

    public function getRoles(): array
    {
        return [self::ROLE];
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        $id = $this->clientAppId->toString();
        \assert('' !== $id);

        return $id;
    }

    /** No credentials are held in memory; kept only because UserInterface still declares it. */
    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}
