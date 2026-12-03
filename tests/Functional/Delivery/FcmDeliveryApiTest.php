<?php

declare(strict_types=1);

namespace App\Tests\Functional\Delivery;

use App\Tests\Functional\ApiTestCase;
use App\Tests\Support\FakeGoogleApis;
use App\Tests\Support\PushFixtures;

/**
 * Same pipeline as Web Push, second channel. Google is FakeGoogleApis (mock_response_factory);
 * credentials come from the FCM_SERVICE_ACCOUNT_FILE fallback generated in tests/bootstrap.php.
 */
final class FcmDeliveryApiTest extends ApiTestCase
{
    public function testOneNotificationReachesWebAndAndroidDevicesAndExpiresDeadTokens(): void
    {
        $app = $this->createClientApp();
        $this->register($app->plainApiKey, ['channel' => 'web_push', 'endpoint' => PushFixtures::endpoint('laptop'), 'keys' => PushFixtures::keys()]);
        $this->register($app->plainApiKey, ['channel' => 'fcm', 'endpoint' => 'fcm-token-pixel']);
        $this->register($app->plainApiKey, ['channel' => 'fcm', 'endpoint' => 'fcm-token-gone']);

        $this->api('POST', '/v1/notifications', $app->plainApiKey, [
            'userId' => 'user-42',
            'type' => 'order.shipped',
            'title' => 'Your order is on its way',
            'body' => 'Driver arrives in 20 minutes.',
            'url' => '/orders/42',
        ]);
        self::assertResponseStatusCodeSame(202);
        $id = $this->json()['id'];
        \assert(\is_string($id));

        // Inspect what reached "Google" before the next request reboots the kernel.
        $google = static::getContainer()->get(FakeGoogleApis::class);
        $send = array_values(array_filter($google->requests, static fn (array $r): bool => str_contains($r['url'], 'messages:send')));
        self::assertCount(2, $send);
        self::assertStringContainsString('/v1/projects/dispatch-notify-test/messages:send', $send[0]['url']);
        self::assertStringContainsString('"title":"Your order is on its way"', $send[0]['body']);

        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        self::assertSame(3, $this->json()['deviceCount']);
        self::assertSame(['sent' => 2, 'failed' => 1, 'pending' => 0], $this->json()['summary']);

        $this->api('GET', '/v1/users/user-42/subscriptions', $app->plainApiKey);
        $devices = $this->json()['data'];
        self::assertIsArray($devices);
        self::assertCount(2, $devices, 'the UNREGISTERED FCM token was expired');
    }

    /** @param array<string, mixed> $device */
    private function register(string $apiKey, array $device): void
    {
        $this->api('POST', '/v1/subscriptions', $apiKey, ['userId' => 'user-42'] + $device);
        self::assertResponseStatusCodeSame(201);
    }
}
