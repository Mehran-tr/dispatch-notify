<?php

declare(strict_types=1);

namespace App\Tests\Functional\Notification;

use App\Tests\Functional\ApiTestCase;
use App\Tests\Support\PushFixtures;

/**
 * End-to-end: in the test environment the fanout and deliveries transports are sync://, and
 * the push service is FakeWebPushGateway. So one POST runs intake -> outbox -> fan-out -> send.
 */
final class NotificationApiTest extends ApiTestCase
{
    public function testDeliversToEveryActiveDeviceOfTheUser(): void
    {
        $app = $this->createClientApp();
        $this->registerDevice($app->plainApiKey, 'phone');
        $this->registerDevice($app->plainApiKey, 'gone');

        $this->api('POST', '/v1/notifications', $app->plainApiKey, $this->notificationBody());
        self::assertResponseStatusCodeSame(202);
        $id = $this->json()['id'];
        \assert(\is_string($id));
        self::assertResponseHeaderSame('Location', '/v1/notifications/'.$id);

        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        self::assertResponseIsSuccessful();
        $details = $this->json();

        self::assertSame('dispatched', $details['status']);
        self::assertSame(2, $details['deviceCount']);
        self::assertSame(['sent' => 1, 'failed' => 1, 'pending' => 0], $details['summary']);

        $byStatus = array_column(\is_array($details['deliveries']) ? $details['deliveries'] : [], 'providerStatus', 'status');
        self::assertSame(['sent' => 201, 'failed' => 410], $byStatus);
    }

    public function testDeviceReportedGoneIsExpiredAndNoLongerTargeted(): void
    {
        $app = $this->createClientApp();
        $this->registerDevice($app->plainApiKey, 'phone');
        $this->registerDevice($app->plainApiKey, 'gone');

        $this->api('POST', '/v1/notifications', $app->plainApiKey, $this->notificationBody());

        $this->api('GET', '/v1/users/user-42/subscriptions', $app->plainApiKey);
        $devices = $this->json()['data'];
        self::assertIsArray($devices);
        self::assertCount(1, $devices, 'the 410 device was expired via the DeviceUnreachable event');

        $this->api('POST', '/v1/notifications', $app->plainApiKey, ['title' => 'Second'] + $this->notificationBody());
        $id = $this->json()['id'];
        \assert(\is_string($id));
        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        self::assertSame(1, $this->json()['deviceCount']);
    }

    public function testTransientFailureIsScheduledForRetry(): void
    {
        $app = $this->createClientApp();
        $this->registerDevice($app->plainApiKey, 'flaky');

        $this->api('POST', '/v1/notifications', $app->plainApiKey, $this->notificationBody());
        $id = $this->json()['id'];
        \assert(\is_string($id));

        // The delayed retry message is held by HoldDelayedMessagesPublisher (the full retry loop is unit-tested).
        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        $deliveries = $this->json()['deliveries'];
        self::assertIsArray($deliveries);
        self::assertIsArray($deliveries[0]);
        self::assertSame('retrying', $deliveries[0]['status']);
        self::assertSame('transient', $deliveries[0]['failureKind']);
        self::assertSame(1, $deliveries[0]['attempts']);
        self::assertSame(503, $deliveries[0]['providerStatus']);
    }

    public function testBulkNotificationsAreDeliveredThroughTheBulkLane(): void
    {
        $app = $this->createClientApp();
        $this->registerDevice($app->plainApiKey, 'phone');

        $this->api('POST', '/v1/notifications', $app->plainApiKey, ['category' => 'bulk', 'type' => 'promo.black-friday'] + $this->notificationBody());
        self::assertResponseStatusCodeSame(202);
        $id = $this->json()['id'];
        \assert(\is_string($id));

        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        self::assertSame('bulk', $this->json()['category']);
        $summary = $this->json()['summary'];
        self::assertIsArray($summary);
        self::assertSame(1, $summary['sent']);
    }

    public function testUserWithoutDevicesIsAcceptedAndDispatchedToNobody(): void
    {
        $app = $this->createClientApp();

        $this->api('POST', '/v1/notifications', $app->plainApiKey, $this->notificationBody());
        $id = $this->json()['id'];
        \assert(\is_string($id));

        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        self::assertSame(0, $this->json()['deviceCount']);
        self::assertSame([], $this->json()['deliveries']);
    }

    public function testIdempotencyKeyReplaysTheOriginalResponse(): void
    {
        $app = $this->createClientApp();
        $this->registerDevice($app->plainApiKey, 'phone');

        $this->apiWithIdempotencyKey($app->plainApiKey, 'order-42-shipped', $this->notificationBody());
        self::assertResponseStatusCodeSame(202);
        $id = $this->json()['id'];
        \assert(\is_string($id));

        $this->apiWithIdempotencyKey($app->plainApiKey, 'order-42-shipped', $this->notificationBody());
        self::assertResponseStatusCodeSame(202);
        self::assertResponseHeaderSame('Idempotent-Replayed', 'true');
        self::assertSame($id, $this->json()['id']);

        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        $summary = $this->json()['summary'];
        self::assertIsArray($summary);
        self::assertSame(1, $summary['sent'], 'the device must be notified exactly once');
    }

    public function testIdempotencyKeyReusedWithDifferentBodyIs422(): void
    {
        $app = $this->createClientApp();

        $this->apiWithIdempotencyKey($app->plainApiKey, 'k-1', $this->notificationBody());
        $this->apiWithIdempotencyKey($app->plainApiKey, 'k-1', ['title' => 'Different'] + $this->notificationBody());

        self::assertResponseStatusCodeSame(422);
    }

    public function testInvalidNotificationsAreRejected(): void
    {
        $app = $this->createClientApp();

        $this->api('POST', '/v1/notifications', $app->plainApiKey, ['userId' => 'user-42', 'type' => 'x']);
        self::assertResponseStatusCodeSame(422);

        $this->api('POST', '/v1/notifications', $app->plainApiKey, ['tag' => 'has spaces'] + $this->notificationBody());
        self::assertResponseStatusCodeSame(422);

        $this->api('POST', '/v1/notifications', $app->plainApiKey, ['urgency' => 'asap'] + $this->notificationBody());
        self::assertResponseStatusCodeSame(422);

        $this->api('POST', '/v1/notifications', $app->plainApiKey, ['category' => 'spam'] + $this->notificationBody());
        self::assertResponseStatusCodeSame(422);
    }

    public function testTenantsCannotReadEachOthersNotifications(): void
    {
        $owner = $this->createClientApp('owner');
        $intruder = $this->createClientApp('intruder');

        $this->api('POST', '/v1/notifications', $owner->plainApiKey, $this->notificationBody());
        $id = $this->json()['id'];
        \assert(\is_string($id));

        $this->api('GET', '/v1/notifications/'.$id, $intruder->plainApiKey);
        self::assertResponseStatusCodeSame(404);

        $this->api('GET', '/v1/notifications/not-a-uuid', $owner->plainApiKey);
        self::assertResponseStatusCodeSame(404);
    }

    private function registerDevice(string $apiKey, string $endpointSuffix): void
    {
        $this->api('POST', '/v1/subscriptions', $apiKey, [
            'userId' => 'user-42',
            'channel' => 'web_push',
            'endpoint' => PushFixtures::endpoint($endpointSuffix),
            'keys' => PushFixtures::keys(),
        ]);
        self::assertResponseStatusCodeSame(201);
    }

    /** @param array<string, mixed> $body */
    private function apiWithIdempotencyKey(string $apiKey, string $key, array $body): void
    {
        $this->client->request('POST', '/v1/notifications', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_API_KEY' => $apiKey,
            'HTTP_IDEMPOTENCY_KEY' => $key,
        ], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function notificationBody(): array
    {
        return [
            'userId' => 'user-42',
            'type' => 'order.shipped',
            'title' => 'Your order is on its way',
            'body' => 'Driver arrives in about 20 minutes.',
            'url' => '/orders/42',
            'tag' => 'order-42',
            'data' => ['orderId' => 42],
            'urgency' => 'high',
            'ttl' => 3600,
        ];
    }
}
