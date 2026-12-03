<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Infrastructure\Fcm;

use App\Delivery\Infrastructure\Channel\Fcm\GoogleServiceAccountJwt;
use App\Tests\Support\TestServiceAccount;
use PHPUnit\Framework\TestCase;

final class GoogleServiceAccountJwtTest extends TestCase
{
    public function testAssertionIsAValidRs256JwtForTheFcmScope(): void
    {
        $credentials = TestServiceAccount::credentials();
        $jwt = GoogleServiceAccountJwt::create($credentials, new \DateTimeImmutable('@1764670000'));

        [$header, $claims, $signature] = explode('.', $jwt);
        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT'], self::decode($header));
        self::assertSame([
            'iss' => 'push@acme-delivery-prod.iam.gserviceaccount.com',
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => 1764670000,
            'exp' => 1764673600,
        ], self::decode($claims));

        $privateKey = openssl_pkey_get_private($credentials->privateKeyPem);
        self::assertNotFalse($privateKey);
        $publicKey = openssl_pkey_get_details($privateKey);
        self::assertIsArray($publicKey);
        self::assertArrayHasKey('key', $publicKey);
        self::assertIsString($publicKey['key']);
        self::assertSame(1, openssl_verify($header.'.'.$claims, self::raw($signature), $publicKey['key'], \OPENSSL_ALGO_SHA256));
    }

    /** @return array<string, mixed> */
    private static function decode(string $segment): array
    {
        $decoded = json_decode(self::raw($segment), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($decoded));
        /** @var array<string, mixed> $decoded */

        return $decoded;
    }

    private static function raw(string $segment): string
    {
        return (string) base64_decode(strtr($segment, '-_', '+/'), true);
    }
}
