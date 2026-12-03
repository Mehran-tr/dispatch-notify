<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Contract\FcmCredentials;

/** Throw-away Google service account keys for tests (generated, never committed). */
final class TestServiceAccount
{
    /** @var array<string, string> */
    private static array $pems = [];

    public static function json(string $projectId = 'acme-delivery-prod'): string
    {
        return json_encode([
            'type' => 'service_account',
            'project_id' => $projectId,
            'client_email' => 'push@'.$projectId.'.iam.gserviceaccount.com',
            'private_key' => self::pem($projectId),
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    public static function credentials(string $projectId = 'acme-delivery-prod'): FcmCredentials
    {
        return new FcmCredentials($projectId, 'push@'.$projectId.'.iam.gserviceaccount.com', self::pem($projectId));
    }

    public static function pem(string $projectId = 'acme-delivery-prod'): string
    {
        if (!isset(self::$pems[$projectId])) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
            \assert(false !== $key);
            openssl_pkey_export($key, $pem);
            \assert(\is_string($pem));
            self::$pems[$projectId] = $pem;
        }

        return self::$pems[$projectId];
    }
}
