<?php

declare(strict_types=1);

namespace App\ClientApp\Infrastructure\Security;

use App\ClientApp\Domain\ClientAppRepository;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Infrastructure\Security\ClientAppUser;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The firewall is stateless, so this provider is only used for loading by identifier
 * (e.g. impersonation in tests); authentication itself goes through ApiKeyAuthenticator.
 *
 * @implements UserProviderInterface<ClientAppUser>
 */
final readonly class ClientAppUserProvider implements UserProviderInterface
{
    public function __construct(private ClientAppRepository $clientApps)
    {
    }

    public function loadUserByIdentifier(string $identifier): ClientAppUser
    {
        try {
            $clientApp = $this->clientApps->byId(ClientAppId::fromString($identifier));
        } catch (InvalidValue) {
            $clientApp = null;
        }

        if (null === $clientApp) {
            $e = new UserNotFoundException();
            $e->setUserIdentifier($identifier);
            throw $e;
        }

        return new ClientAppUser($clientApp->id(), $clientApp->name());
    }

    public function refreshUser(UserInterface $user): ClientAppUser
    {
        if (!$user instanceof ClientAppUser) {
            throw new UnsupportedUserException(\sprintf('Unsupported user class "%s".', $user::class));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return ClientAppUser::class === $class || is_subclass_of($class, ClientAppUser::class);
    }
}
