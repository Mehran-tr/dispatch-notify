<?php

declare(strict_types=1);

namespace App\ClientApp\Infrastructure\Contract;

use App\ClientApp\Application\Port\SecretCipher;
use App\ClientApp\Domain\ClientAppRepository;
use App\Shared\Application\Contract\VapidKeyProvider;
use App\Shared\Application\Contract\VapidKeys;
use App\Shared\Domain\ClientAppId;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Per-app keys, decrypted on demand; falls back to the deployment-wide VAPID_* keys for apps
 * created before v0.4. Decrypted keys are memoised per worker process (one decrypt per app).
 */
final class RepositoryVapidKeyProvider implements VapidKeyProvider
{
    /** @var array<string, VapidKeys|null> */
    private array $cache = [];

    public function __construct(
        private readonly ClientAppRepository $clientApps,
        private readonly SecretCipher $cipher,
        #[Autowire(env: 'VAPID_SUBJECT')]
        private readonly string $subject,
        #[Autowire(env: 'VAPID_PUBLIC_KEY')]
        private readonly string $defaultPublicKey,
        #[Autowire(env: 'VAPID_PRIVATE_KEY')]
        #[\SensitiveParameter]
        private readonly string $defaultPrivateKey,
    ) {
    }

    public function forClientApp(ClientAppId $clientAppId): ?VapidKeys
    {
        $key = $clientAppId->toString();
        if (\array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $app = $this->clientApps->byId($clientAppId);
        $publicKey = $app?->vapidPublicKey();
        $privateKey = $app?->encryptedVapidPrivateKey();

        $keys = match (true) {
            null !== $publicKey && null !== $privateKey => new VapidKeys($this->subject, $publicKey, $this->cipher->decrypt($privateKey)),
            '' !== $this->defaultPublicKey && '' !== $this->defaultPrivateKey => new VapidKeys($this->subject, $this->defaultPublicKey, $this->defaultPrivateKey),
            default => null,
        };

        return $this->cache[$key] = $keys;
    }
}
