<?php

declare(strict_types=1);

namespace App\Tests\Functional\Preference;

use App\Tests\Functional\ApiTestCase;

final class PreferencesApiTest extends ApiTestCase
{
    public function testUserWithoutPreferencesGetsDefaults(): void
    {
        $app = $this->createClientApp();

        $this->api('GET', '/v1/users/user-42/preferences', $app->plainApiKey);

        self::assertResponseIsSuccessful();
        self::assertSame(['userId' => 'user-42', 'timezone' => 'UTC', 'quietHours' => null, 'mutedTypes' => [], 'mutedCategories' => [], 'updatedAt' => null], $this->json());
    }

    public function testPutReplacesThePreferences(): void
    {
        $app = $this->createClientApp();

        $this->api('PUT', '/v1/users/user-42/preferences', $app->plainApiKey, [
            'timezone' => 'Europe/Berlin',
            'quietHours' => ['start' => '22:00', 'end' => '07:00'],
            'mutedTypes' => ['promo.weekly'],
            'mutedCategories' => ['bulk'],
        ]);
        self::assertResponseIsSuccessful();

        $this->api('GET', '/v1/users/user-42/preferences', $app->plainApiKey);
        self::assertSame('Europe/Berlin', $this->json()['timezone']);
        self::assertSame(['start' => '22:00', 'end' => '07:00'], $this->json()['quietHours']);

        $this->api('PUT', '/v1/users/user-42/preferences', $app->plainApiKey, ['timezone' => 'UTC']);
        $this->api('GET', '/v1/users/user-42/preferences', $app->plainApiKey);
        self::assertNull($this->json()['quietHours'], 'PUT semantics: omitted fields reset');
        self::assertSame([], $this->json()['mutedTypes']);
    }

    public function testInvalidPreferencesAreRejected(): void
    {
        $app = $this->createClientApp();

        foreach ([
            ['timezone' => 'Mars/Olympus'],
            ['timezone' => 'UTC', 'quietHours' => ['start' => '25:00', 'end' => '07:00']],
            ['timezone' => 'UTC', 'mutedCategories' => ['spam']],
        ] as $body) {
            $this->api('PUT', '/v1/users/user-42/preferences', $app->plainApiKey, $body);
            self::assertResponseStatusCodeSame(422, json_encode($body, \JSON_THROW_ON_ERROR));
        }
    }

    public function testPreferencesAreScopedPerClientApp(): void
    {
        $a = $this->createClientApp('a');
        $b = $this->createClientApp('b');

        $this->api('PUT', '/v1/users/user-42/preferences', $a->plainApiKey, ['timezone' => 'Asia/Tokyo']);
        $this->api('GET', '/v1/users/user-42/preferences', $b->plainApiKey);

        self::assertSame('UTC', $this->json()['timezone']);
    }
}
