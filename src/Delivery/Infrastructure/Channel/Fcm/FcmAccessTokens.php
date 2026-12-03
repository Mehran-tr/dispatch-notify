<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\Fcm;

use App\Shared\Application\Contract\FcmCredentials;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Exchanges the signed assertion for a 1-hour access token and keeps it per service account
 * for the life of the worker (refreshed a minute before it expires, or when FCM answers 401).
 */
final class FcmAccessTokens
{
    private const int REFRESH_MARGIN_SECONDS = 60;

    /** @var array<string, array{token: string, expiresAt: int}> */
    private array $tokens = [];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ClockInterface $clock,
    ) {
    }

    public function for(FcmCredentials $credentials): string
    {
        $now = $this->clock->now();
        $cached = $this->tokens[$credentials->clientEmail] ?? null;
        if (null !== $cached && $cached['expiresAt'] - self::REFRESH_MARGIN_SECONDS > $now->getTimestamp()) {
            return $cached['token'];
        }

        $response = $this->httpClient->request('POST', $credentials->tokenUri, [
            'body' => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => GoogleServiceAccountJwt::create($credentials, $now),
            ],
            'timeout' => 10,
        ]);
        $data = $response->toArray(); // throws on 4xx/5xx: the caller turns it into a transient failure

        $token = $data['access_token'] ?? null;
        $expiresIn = $data['expires_in'] ?? 3600;
        if (!\is_string($token) || !is_numeric($expiresIn)) {
            throw new \RuntimeException('Unexpected response from the Google token endpoint.');
        }

        $this->tokens[$credentials->clientEmail] = ['token' => $token, 'expiresAt' => $now->getTimestamp() + (int) $expiresIn];

        return $token;
    }

    public function forget(FcmCredentials $credentials): void
    {
        unset($this->tokens[$credentials->clientEmail]);
    }
}
