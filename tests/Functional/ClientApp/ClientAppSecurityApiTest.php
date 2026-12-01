<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClientApp;

use App\Tests\Functional\ApiTestCase;
use App\Tests\Support\FixedVapidKeyGenerator;

final class ClientAppSecurityApiTest extends ApiTestCase
{
    private const string URI = '/v1/users/user-42/subscriptions';

    public function testAppRequiringSignaturesRejectsUnsignedRequests(): void
    {
        $app = $this->createClientApp(requireSigning: true);

        $this->api('GET', self::URI, $app->plainApiKey);

        self::assertResponseStatusCodeSame(401);
        $detail = $this->json()['detail'];
        \assert(\is_string($detail));
        self::assertStringContainsString('requires signed requests', $detail);
    }

    public function testValidSignatureIsAccepted(): void
    {
        $app = $this->createClientApp(requireSigning: true);

        $this->signedApi($app, 'GET', self::URI);

        self::assertResponseIsSuccessful();
    }

    public function testWrongSecretStaleTimestampAndReplayAreRejected(): void
    {
        $app = $this->createClientApp(requireSigning: true);

        $this->signedApi($app, 'GET', self::URI, secret: 'dn_sig_guessed');
        self::assertResponseStatusCodeSame(401);

        $this->signedApi($app, 'GET', self::URI, timestamp: time() - 3600);
        self::assertResponseStatusCodeSame(401);

        // Replay protection lives in the (in-memory, in tests) cache: keep one kernel for both calls.
        $this->client->disableReboot();
        $timestamp = time();
        $this->signedApi($app, 'GET', self::URI, timestamp: $timestamp);
        self::assertResponseIsSuccessful();
        $this->signedApi($app, 'GET', self::URI, timestamp: $timestamp);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('Replayed request.', $this->json()['detail']);
    }

    public function testSignatureIsOptionalButVerifiedForOtherApps(): void
    {
        $app = $this->createClientApp();

        $this->api('GET', self::URI, $app->plainApiKey);
        self::assertResponseIsSuccessful();

        $this->signedApi($app, 'GET', self::URI, secret: 'dn_sig_wrong');
        self::assertResponseStatusCodeSame(401, 'a signature that is sent must be valid');
    }

    public function testEachAppPublishesItsOwnVapidPublicKey(): void
    {
        $app = $this->createClientApp();

        $this->api('GET', '/v1/web-push/public-key', $app->plainApiKey);

        self::assertResponseIsSuccessful();
        self::assertSame(['publicKey' => FixedVapidKeyGenerator::PUBLIC_KEY], $this->json());
    }

    public function testApiRateLimitPerClientApp(): void
    {
        $app = $this->createClientApp();
        $other = $this->createClientApp('other');
        // The limiter state is filesystem-backed in tests: the budget is 20/min (.env.test).
        $this->client->disableReboot();

        for ($i = 1; $i <= 20; ++$i) {
            $this->api('GET', self::URI, $app->plainApiKey);
            self::assertResponseIsSuccessful();
        }
        self::assertResponseHeaderSame('X-RateLimit-Remaining', '0');

        $this->api('GET', self::URI, $app->plainApiKey);
        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');

        $this->api('GET', self::URI, $other->plainApiKey);
        self::assertResponseIsSuccessful('another tenant has its own budget');
    }
}
