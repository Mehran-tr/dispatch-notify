<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\WebPush;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * LOAD TESTING ONLY (WEB_PUSH_GATEWAY=simulated). Stands in for FCM/Mozilla/Apple so a load test
 * measures *this* system (API, outbox, queues, workers, database), not a third party's rate
 * limits, and never sends 1.5M real pushes.
 *
 * Models a batch of concurrent requests: the batch takes as long as its slowest request
 * (latency ± 50 % jitter), and each request independently succeeds, reports the device gone
 * (410), or fails transiently (503) at the configured rates.
 */
final readonly class SimulatedWebPushGateway implements WebPushGateway
{
    public function __construct(
        #[Autowire(env: 'int:SIMULATED_PUSH_LATENCY_MS')]
        private int $latencyMs = 80,
        #[Autowire(env: 'float:SIMULATED_PUSH_GONE_RATE')]
        private float $goneRate = 0.005,
        #[Autowire(env: 'float:SIMULATED_PUSH_ERROR_RATE')]
        private float $errorRate = 0.01,
    ) {
    }

    public function sendBatch(array $requests): array
    {
        if ([] === $requests) {
            return [];
        }

        $slowestMs = 0;
        $responses = [];
        foreach ($requests as $request) {
            $slowestMs = max($slowestMs, (int) round($this->latencyMs * (0.5 + mt_rand() / mt_getrandmax())));
            $roll = mt_rand() / mt_getrandmax();

            $responses[] = match (true) {
                $roll < $this->goneRate => new GatewayResponse(410, 'Gone (simulated)'),
                $roll < $this->goneRate + $this->errorRate => new GatewayResponse(503, 'Service Unavailable (simulated)', 5),
                default => new GatewayResponse(201, 'Created (simulated)'),
            };
        }

        usleep($slowestMs * 1000);

        return $responses;
    }
}
