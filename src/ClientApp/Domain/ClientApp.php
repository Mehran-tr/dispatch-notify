<?php

declare(strict_types=1);

namespace App\ClientApp\Domain;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;

/**
 * A tenant: an application that sends notifications through this service.
 *
 * Secrets the service must be able to *use* (HMAC signing secret, VAPID private key) are stored
 * encrypted; the API key, which only needs to be *checked*, is stored as a hash. The domain only
 * ever sees ciphertext: encryption is an Application port (SecretCipher).
 *
 * Not final: Doctrine may need to proxy it.
 */
class ClientApp
{
    public const int NAME_MAX_LENGTH = 100;

    private ?string $encryptedSigningSecret = null;
    private bool $requireSignedRequests = false;
    private ?string $vapidPublicKey = null;
    private ?string $encryptedVapidPrivateKey = null;
    private ?string $encryptedFcmServiceAccount = null;

    private function __construct(
        private ClientAppId $id,
        private string $name,
        private string $apiKeyHash,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public static function register(
        ClientAppId $id,
        string $name,
        ApiKey $apiKey,
        ClientAppCredentials $credentials,
        bool $requireSignedRequests,
        \DateTimeImmutable $now,
    ): self {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw InvalidValue::because(\sprintf('Client app name must be 1-%d characters long.', self::NAME_MAX_LENGTH));
        }

        $app = new self($id, $name, $apiKey->hash(), $now);
        $app->encryptedSigningSecret = $credentials->encryptedSigningSecret;
        $app->vapidPublicKey = $credentials->vapidPublicKey;
        $app->encryptedVapidPrivateKey = $credentials->encryptedVapidPrivateKey;
        $app->requireSignedRequests = $requireSignedRequests;

        return $app;
    }

    public function id(): ClientAppId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function apiKeyHash(): string
    {
        return $this->apiKeyHash;
    }

    public function encryptedSigningSecret(): ?string
    {
        return $this->encryptedSigningSecret;
    }

    /** Apps created before v0.4 have no signing secret and cannot require signatures. */
    public function requiresSignedRequests(): bool
    {
        return $this->requireSignedRequests && null !== $this->encryptedSigningSecret;
    }

    /** Sets or replaces the Firebase service account this app sends FCM messages with (ciphertext). */
    public function configureFcm(string $encryptedServiceAccount): void
    {
        $this->encryptedFcmServiceAccount = $encryptedServiceAccount;
    }

    public function encryptedFcmServiceAccount(): ?string
    {
        return $this->encryptedFcmServiceAccount;
    }

    public function vapidPublicKey(): ?string
    {
        return $this->vapidPublicKey;
    }

    public function encryptedVapidPrivateKey(): ?string
    {
        return $this->encryptedVapidPrivateKey;
    }
}
