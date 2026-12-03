<?php

declare(strict_types=1);

namespace App\ClientApp\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/**
 * The JSON key file Google issues for a service account, validated on the way in so a typo is
 * reported when the operator configures the app, not at 3 a.m. when the first push fails.
 */
final readonly class FcmServiceAccount
{
    private function __construct(
        public string $projectId,
        public string $clientEmail,
        #[\SensitiveParameter]
        public string $privateKeyPem,
        public string $tokenUri,
    ) {
    }

    public static function fromJson(#[\SensitiveParameter] string $json): self
    {
        try {
            $data = json_decode($json, true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw InvalidValue::because('The FCM service account is not valid JSON.');
        }
        if (!\is_array($data) || 'service_account' !== ($data['type'] ?? null)) {
            throw InvalidValue::because('Expected a Google service account key file ("type": "service_account").');
        }

        $projectId = $data['project_id'] ?? null;
        $clientEmail = $data['client_email'] ?? null;
        $privateKey = $data['private_key'] ?? null;
        $tokenUri = $data['token_uri'] ?? 'https://oauth2.googleapis.com/token';

        if (!\is_string($projectId) || 1 !== preg_match('/^[a-z][a-z0-9\-]{4,61}[a-z0-9]$/', $projectId)) {
            throw InvalidValue::because('Service account "project_id" is missing or malformed.');
        }
        if (!\is_string($clientEmail) || !str_contains($clientEmail, '@')) {
            throw InvalidValue::because('Service account "client_email" is missing.');
        }
        if (!\is_string($privateKey) || !str_contains($privateKey, 'PRIVATE KEY-----') || false === openssl_pkey_get_private($privateKey)) {
            throw InvalidValue::because('Service account "private_key" is missing or not a valid PEM key.');
        }
        if (!\is_string($tokenUri) || !str_starts_with($tokenUri, 'https://')) {
            throw InvalidValue::because('Service account "token_uri" must be an https:// URL.');
        }

        return new self($projectId, $clientEmail, $privateKey, $tokenUri);
    }

    public function toJson(): string
    {
        return json_encode([
            'type' => 'service_account',
            'project_id' => $this->projectId,
            'client_email' => $this->clientEmail,
            'private_key' => $this->privateKeyPem,
            'token_uri' => $this->tokenUri,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }
}
