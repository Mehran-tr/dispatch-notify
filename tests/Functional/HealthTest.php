<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class HealthTest extends ApiTestCase
{
    public function testReportsHealthyWhenDatabaseIsReachable(): void
    {
        $this->client->request('GET', '/health');

        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], $this->json());
    }
}
