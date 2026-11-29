<?php

declare(strict_types=1);

namespace App\ClientApp\Domain;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;

/**
 * A tenant: an application that sends notifications through this service.
 * Per-app provider credentials (VAPID keys, FCM service account) will be attached here in v0.2+.
 */
class ClientApp
{
    public const int NAME_MAX_LENGTH = 100;

    private function __construct(
        private ClientAppId $id,
        private string $name,
        private string $apiKeyHash,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public static function register(ClientAppId $id, string $name, ApiKey $apiKey, \DateTimeImmutable $now): self
    {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw InvalidValue::because(\sprintf('Client app name must be 1-%d characters long.', self::NAME_MAX_LENGTH));
        }

        return new self($id, $name, $apiKey->hash(), $now);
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
}
