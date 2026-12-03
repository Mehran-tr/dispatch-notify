<?php

declare(strict_types=1);

namespace App\ClientApp\Infrastructure\Contract;

use App\ClientApp\Application\Port\SecretCipher;
use App\ClientApp\Domain\ClientAppRepository;
use App\ClientApp\Domain\FcmServiceAccount;
use App\Shared\Application\Contract\FcmCredentials;
use App\Shared\Application\Contract\FcmCredentialsProvider;
use App\Shared\Domain\ClientAppId;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Per-app service account (decrypted on demand, memoised per worker), falling back to a
 * deployment-wide key file (FCM_SERVICE_ACCOUNT_FILE) when an app has none of its own.
 */
final class RepositoryFcmCredentialsProvider implements FcmCredentialsProvider
{
    /** @var array<string, FcmCredentials|null> */
    private array $cache = [];

    public function __construct(
        private readonly ClientAppRepository $clientApps,
        private readonly SecretCipher $cipher,
        #[Autowire(env: 'FCM_SERVICE_ACCOUNT_FILE')]
        private readonly string $defaultKeyFile = '',
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir = '',
    ) {
    }

    public function forClientApp(ClientAppId $clientAppId): ?FcmCredentials
    {
        $key = $clientAppId->toString();
        if (\array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $encrypted = $this->clientApps->byId($clientAppId)?->encryptedFcmServiceAccount();
        $json = null !== $encrypted ? $this->cipher->decrypt($encrypted) : $this->defaultKeyFileContents();

        return $this->cache[$key] = null === $json ? null : self::toCredentials(FcmServiceAccount::fromJson($json));
    }

    private function defaultKeyFileContents(): ?string
    {
        if ('' === $this->defaultKeyFile) {
            return null;
        }

        $path = str_starts_with($this->defaultKeyFile, '/') ? $this->defaultKeyFile : $this->projectDir.'/'.$this->defaultKeyFile;
        $json = is_file($path) ? file_get_contents($path) : false;

        return false === $json ? null : $json;
    }

    private static function toCredentials(FcmServiceAccount $account): FcmCredentials
    {
        return new FcmCredentials($account->projectId, $account->clientEmail, $account->privateKeyPem, $account->tokenUri);
    }
}
