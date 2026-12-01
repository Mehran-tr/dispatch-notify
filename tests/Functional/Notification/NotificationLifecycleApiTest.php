<?php

declare(strict_types=1);

namespace App\Tests\Functional\Notification;

use App\Tests\Functional\ApiTestCase;
use App\Tests\Support\PushFixtures;

/** Scheduling, cancellation and the recipient's preferences (mute, quiet hours) end to end. */
final class NotificationLifecycleApiTest extends ApiTestCase
{
    public function testScheduledNotificationWaitsAndCanBeCancelled(): void
    {
        $app = $this->createClientApp();
        $this->registerDevice($app->plainApiKey);

        $sendAt = (new \DateTimeImmutable('+2 hours'))->format(\DATE_ATOM);
        $id = $this->send($app->plainApiKey, ['sendAt' => $sendAt]);

        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        self::assertSame('scheduled', $this->json()['status']);
        self::assertSame([], $this->json()['deliveries']);

        $this->api('DELETE', '/v1/notifications/'.$id, $app->plainApiKey);
        self::assertResponseStatusCodeSame(204);
        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        self::assertSame('cancelled', $this->json()['status']);
    }

    public function testDispatchedNotificationCannotBeCancelled(): void
    {
        $app = $this->createClientApp();
        $id = $this->send($app->plainApiKey);

        $this->api('DELETE', '/v1/notifications/'.$id, $app->plainApiKey);

        self::assertResponseStatusCodeSame(409);
    }

    public function testMutedTypeIsSuppressed(): void
    {
        $app = $this->createClientApp();
        $this->registerDevice($app->plainApiKey);
        $this->api('PUT', '/v1/users/user-42/preferences', $app->plainApiKey, ['timezone' => 'UTC', 'mutedTypes' => ['order.shipped']]);

        $id = $this->send($app->plainApiKey);

        $this->api('GET', '/v1/notifications/'.$id, $app->plainApiKey);
        self::assertSame('suppressed', $this->json()['status']);
        $suppressionReason = $this->json()['suppressionReason'];
        \assert(\is_string($suppressionReason));
        self::assertStringContainsString('muted', $suppressionReason);
        self::assertSame([], $this->json()['deliveries']);
    }

    public function testQuietHoursDeferNormalButNotHighUrgency(): void
    {
        $app = $this->createClientApp();
        $this->registerDevice($app->plainApiKey);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->api('PUT', '/v1/users/user-42/preferences', $app->plainApiKey, [
            'timezone' => 'UTC',
            'quietHours' => ['start' => $now->modify('-1 hour')->format('H:i'), 'end' => $now->modify('+1 hour')->format('H:i')],
        ]);

        $deferred = $this->send($app->plainApiKey, ['urgency' => 'normal']);
        $this->api('GET', '/v1/notifications/'.$deferred, $app->plainApiKey);
        self::assertSame('deferred', $this->json()['status']);
        self::assertNotNull($this->json()['deferredUntil']);

        $urgent = $this->send($app->plainApiKey, ['urgency' => 'high', 'title' => 'Your code is 123456']);
        $this->api('GET', '/v1/notifications/'.$urgent, $app->plainApiKey);
        self::assertSame('dispatched', $this->json()['status']);
    }

    public function testInvalidSendAtIsRejected(): void
    {
        $app = $this->createClientApp();

        $this->api('POST', '/v1/notifications', $app->plainApiKey, $this->body(['sendAt' => 'tomorrow']));
        self::assertResponseStatusCodeSame(422);

        $this->api('POST', '/v1/notifications', $app->plainApiKey, $this->body(['sendAt' => (new \DateTimeImmutable('+40 days'))->format(\DATE_ATOM)]));
        self::assertResponseStatusCodeSame(422);
    }

    /** @param array<string, mixed> $overrides */
    private function send(string $apiKey, array $overrides = []): string
    {
        $this->api('POST', '/v1/notifications', $apiKey, $this->body($overrides));
        self::assertResponseStatusCodeSame(202);
        $id = $this->json()['id'];
        \assert(\is_string($id));

        return $id;
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function body(array $overrides = []): array
    {
        return $overrides + ['userId' => 'user-42', 'type' => 'order.shipped', 'title' => 'Your order is on its way', 'urgency' => 'normal'];
    }

    private function registerDevice(string $apiKey): void
    {
        $this->api('POST', '/v1/subscriptions', $apiKey, ['userId' => 'user-42', 'channel' => 'web_push', 'endpoint' => PushFixtures::endpoint('phone'), 'keys' => PushFixtures::keys()]);
        self::assertResponseStatusCodeSame(201);
    }
}
