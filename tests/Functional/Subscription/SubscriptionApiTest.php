<?php

declare(strict_types=1);

namespace App\Tests\Functional\Subscription;

use App\Tests\Functional\ApiTestCase;
use App\Tests\Support\PushFixtures;

final class SubscriptionApiTest extends ApiTestCase
{
    public function testRejectsRequestsWithoutApiKey(): void
    {
        $this->api('POST', '/v1/subscriptions', null, $this->webPushBody());

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
    }

    public function testRejectsUnknownApiKey(): void
    {
        $this->api('POST', '/v1/subscriptions', 'dn_'.str_repeat('0', 64), $this->webPushBody());

        self::assertResponseStatusCodeSame(401);
    }

    public function testRegistersThenUpsertsTheSameEndpoint(): void
    {
        $app = $this->createClientApp();

        $this->api('POST', '/v1/subscriptions', $app->plainApiKey, $this->webPushBody());
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];

        $this->api('POST', '/v1/subscriptions', $app->plainApiKey, $this->webPushBody());
        self::assertResponseStatusCodeSame(200);
        self::assertSame($id, $this->json()['id']);
    }

    public function testValidationErrorsAreProblemDetails(): void
    {
        $app = $this->createClientApp();

        $this->api('POST', '/v1/subscriptions', $app->plainApiKey, ['userId' => '', 'channel' => 'pigeon', 'endpoint' => '']);

        self::assertResponseStatusCodeSame(422);
        $fields = array_column($this->violations(), 'field');
        self::assertContains('userId', $fields);
        self::assertContains('channel', $fields);
        self::assertContains('endpoint', $fields);
    }

    public function testDomainRuleViolationIs422(): void
    {
        $app = $this->createClientApp();

        $this->api('POST', '/v1/subscriptions', $app->plainApiKey, ['endpoint' => 'http://insecure.example.com/x'] + $this->webPushBody());

        self::assertResponseStatusCodeSame(422);
        $detail = $this->json()['detail'];
        self::assertIsString($detail);
        self::assertStringContainsString('https://', $detail);
    }

    public function testListsAndRevokesSubscriptionsOfAUser(): void
    {
        $app = $this->createClientApp();
        $this->api('POST', '/v1/subscriptions', $app->plainApiKey, $this->webPushBody());
        $id = $this->json()['id'];
        \assert(\is_string($id));

        $this->api('GET', '/v1/users/user-42/subscriptions', $app->plainApiKey);
        self::assertResponseIsSuccessful();
        $data = $this->json()['data'];
        self::assertIsArray($data);
        self::assertCount(1, $data);

        $this->api('DELETE', '/v1/subscriptions/'.$id, $app->plainApiKey);
        self::assertResponseStatusCodeSame(204);

        $this->api('GET', '/v1/users/user-42/subscriptions', $app->plainApiKey);
        self::assertSame([], $this->json()['data']);
    }

    public function testTenantsCannotSeeOrRevokeEachOthersSubscriptions(): void
    {
        $owner = $this->createClientApp('owner');
        $intruder = $this->createClientApp('intruder');

        $this->api('POST', '/v1/subscriptions', $owner->plainApiKey, $this->webPushBody());
        $id = $this->json()['id'];
        \assert(\is_string($id));

        $this->api('DELETE', '/v1/subscriptions/'.$id, $intruder->plainApiKey);
        self::assertResponseStatusCodeSame(404);

        $this->api('GET', '/v1/users/user-42/subscriptions', $intruder->plainApiKey);
        self::assertSame([], $this->json()['data']);
    }

    /** @return array<string, mixed> */
    private function webPushBody(): array
    {
        return [
            'userId' => 'user-42',
            'channel' => 'web_push',
            'endpoint' => PushFixtures::endpoint(),
            'keys' => PushFixtures::keys(),
            'userAgent' => 'PHPUnit',
        ];
    }

    /** @return list<array{field: string, message: string}> */
    private function violations(): array
    {
        /** @var list<array{field: string, message: string}> $violations */
        $violations = $this->json()['violations'] ?? [];

        return $violations;
    }
}
