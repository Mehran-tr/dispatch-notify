<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Infrastructure;

use App\Delivery\Infrastructure\Channel\WebPush\SimulatedWebPushGateway;
use App\Delivery\Infrastructure\Channel\WebPush\WebPushRequest;
use App\Shared\Application\Contract\VapidKeys;
use App\Tests\Support\PushFixtures;
use PHPUnit\Framework\TestCase;

final class SimulatedWebPushGatewayTest extends TestCase
{
    public function testHealthyProviderAcceptsEverythingInOrder(): void
    {
        $responses = (new SimulatedWebPushGateway(latencyMs: 0, goneRate: 0.0, errorRate: 0.0))->sendBatch($this->requests(5));

        self::assertCount(5, $responses);
        self::assertSame([201, 201, 201, 201, 201], array_map(static fn ($r): ?int => $r->statusCode, $responses));
    }

    public function testConfiguredFailureRatesAreApplied(): void
    {
        self::assertSame(410, (new SimulatedWebPushGateway(0, goneRate: 1.0, errorRate: 0.0))->sendBatch($this->requests(1))[0]->statusCode);

        $outage = (new SimulatedWebPushGateway(0, goneRate: 0.0, errorRate: 1.0))->sendBatch($this->requests(1))[0];
        self::assertSame(503, $outage->statusCode);
        self::assertSame(5, $outage->retryAfterSeconds);
    }

    public function testABatchTakesAboutAsLongAsItsSlowestRequest(): void
    {
        $started = hrtime(true);
        (new SimulatedWebPushGateway(latencyMs: 20, goneRate: 0.0, errorRate: 0.0))->sendBatch($this->requests(50));
        $elapsedMs = (hrtime(true) - $started) / 1e6;

        // 50 sequential requests would take ~1 s; concurrent ones take one round-trip (<= 30 ms + overhead).
        self::assertLessThan(200, $elapsedMs);
    }

    /** @return list<WebPushRequest> */
    private function requests(int $count): array
    {
        $vapid = new VapidKeys('mailto:test@example.com', 'public', 'private');

        return array_map(
            static fn (int $i): WebPushRequest => new WebPushRequest(PushFixtures::endpoint('d'.$i), PushFixtures::P256DH, PushFixtures::AUTH, '{}', 60, 'normal', null, $vapid),
            range(1, $count),
        );
    }
}
