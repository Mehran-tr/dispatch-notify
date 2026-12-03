<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\Fcm;

use App\Shared\Application\Contract\FcmCredentials;

/**
 * OAuth 2.0 JWT-bearer assertion for a Google service account (RFC 7523), signed RS256 with
 * openssl. A dozen lines instead of a Google SDK dependency for one HTTP call.
 */
final class GoogleServiceAccountJwt
{
    public const string SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    public const int LIFETIME_SECONDS = 3600;

    public static function create(FcmCredentials $credentials, \DateTimeImmutable $now): string
    {
        $issuedAt = $now->getTimestamp();
        $segments = [
            self::base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'], \JSON_THROW_ON_ERROR)),
            self::base64Url((string) json_encode([
                'iss' => $credentials->clientEmail,
                'scope' => self::SCOPE,
                'aud' => $credentials->tokenUri,
                'iat' => $issuedAt,
                'exp' => $issuedAt + self::LIFETIME_SECONDS,
            ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES)),
        ];

        $signature = '';
        if (!openssl_sign(implode('.', $segments), $signature, $credentials->privateKeyPem, \OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Could not sign the service account assertion (invalid private key?).');
        }
        \assert(\is_string($signature));
        $segments[] = self::base64Url($signature);

        return implode('.', $segments);
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
