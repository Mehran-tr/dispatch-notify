<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Delivery\Infrastructure\Channel\WebPush\GatewayResponse;
use App\Delivery\Infrastructure\Channel\WebPush\WebPushGateway;
use App\Delivery\Infrastructure\Channel\WebPush\WebPushRequest;

/**
 * Stands in for real push services. The endpoint's last path segment picks the behaviour:
 *   .../gone  -> 410 (unsubscribed)     .../flaky -> 503
 *   .../slow  -> no response (timeout)  anything else -> 201 Created
 */
final class FakeWebPushGateway implements WebPushGateway
{
    /** @var list<WebPushRequest> */
    public array $sent = [];

    /** @var list<int> size of each batch received */
    public array $batches = [];

    public function sendBatch(array $requests): array
    {
        $this->batches[] = \count($requests);

        $responses = [];
        foreach ($requests as $request) {
            $this->sent[] = $request;
            $responses[] = match (basename((string) parse_url($request->endpoint, \PHP_URL_PATH))) {
                'gone' => new GatewayResponse(410, 'Gone'),
                'flaky' => new GatewayResponse(503, 'Service Unavailable'),
                'slow' => new GatewayResponse(null, 'Operation timed out'),
                default => new GatewayResponse(201, 'Created'),
            };
        }

        return $responses;
    }
}
