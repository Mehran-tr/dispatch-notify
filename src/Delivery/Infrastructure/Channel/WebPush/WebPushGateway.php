<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\WebPush;

/**
 * Seam around the third-party Web Push library (encryption + VAPID + HTTP).
 * WebPushSender owns the business mapping of responses; this only does the protocol work,
 * which lets tests swap in a fake push service.
 */
interface WebPushGateway
{
    /**
     * @param list<WebPushRequest> $requests
     *
     * @return list<GatewayResponse> one response per request, in the same order
     */
    public function sendBatch(array $requests): array;
}
