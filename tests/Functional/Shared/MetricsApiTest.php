<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared;

use App\Tests\Functional\ApiTestCase;
use App\Tests\Support\PushFixtures;

final class MetricsApiTest extends ApiTestCase
{
    public function testExposesPipelineAndHttpMetricsToInternalScrapers(): void
    {
        // Test metrics storage is in-memory: keep one kernel across requests.
        $this->client->disableReboot();
        $app = $this->createClientApp();
        $this->api('POST', '/v1/subscriptions', $app->plainApiKey, ['userId' => 'user-42', 'channel' => 'web_push', 'endpoint' => PushFixtures::endpoint('phone'), 'keys' => PushFixtures::keys()]);
        $this->api('POST', '/v1/notifications', $app->plainApiKey, ['userId' => 'user-42', 'type' => 'order.shipped', 'title' => 'Hi']);
        self::assertResponseStatusCodeSame(202);

        $this->client->request('GET', '/metrics');

        self::assertResponseIsSuccessful();
        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('dispatch_notifications_accepted_total{category="transactional"} 1', $body);
        self::assertStringContainsString('dispatch_fanout_decisions_total{decision="dispatched"} 1', $body);
        self::assertStringContainsString('dispatch_deliveries_total{channel="web_push",outcome="sent"} 1', $body);
        self::assertStringContainsString('dispatch_http_requests_total{route="v1_notifications_send",method="POST",status="202"} 1', $body);
    }

    public function testRefusesScrapesFromOutsideTheAllowedNetworks(): void
    {
        $this->client->request('GET', '/metrics', server: ['REMOTE_ADDR' => '203.0.113.9']);

        self::assertResponseStatusCodeSame(403);
    }
}
