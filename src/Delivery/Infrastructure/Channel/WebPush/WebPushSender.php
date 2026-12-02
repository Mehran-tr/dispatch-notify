<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\WebPush;

use App\Delivery\Domain\Channel\ChannelSender;
use App\Delivery\Domain\Channel\PushMessage;
use App\Delivery\Domain\Channel\SendResult;
use App\Shared\Application\Contract\VapidKeyProvider;
use App\Shared\Domain\ClientAppId;

/** Web Push adapter: maps push-service HTTP responses (RFC 8030) onto SendResult. */
final readonly class WebPushSender implements ChannelSender
{
    /** Channel names are part of the public API contract (see Subscription\Domain\Channel). */
    public const string CHANNEL = 'web_push';

    public function __construct(
        private WebPushGateway $gateway,
        private VapidKeyProvider $vapidKeys,
    ) {
    }

    public function supports(string $channel): bool
    {
        return self::CHANNEL === $channel;
    }

    public function send(PushMessage $message): SendResult
    {
        return $this->sendBatch([$message])[0];
    }

    public function sendBatch(array $messages): array
    {
        /** @var array<int, SendResult> $results */
        $results = [];
        /** @var array<int, WebPushRequest> $requests */
        $requests = [];

        foreach ($messages as $i => $message) {
            $p256dh = $message->credentials['p256dh'] ?? null;
            $auth = $message->credentials['auth'] ?? null;
            if (null === $p256dh || null === $auth) {
                $results[$i] = SendResult::permanentFailure('Subscription is missing its encryption keys.');
                continue;
            }

            $vapid = $this->vapidKeys->forClientApp(ClientAppId::fromString($message->clientAppId));
            if (null === $vapid) {
                $results[$i] = SendResult::permanentFailure('Web Push is not configured for this client app (no VAPID keys).');
                continue;
            }

            $requests[$i] = new WebPushRequest(
                $message->address,
                $p256dh,
                $auth,
                $message->payload,
                $message->ttlSeconds,
                $message->urgency,
                $message->topic,
                $vapid,
            );
        }

        if ([] !== $requests) {
            $responses = $this->gateway->sendBatch(array_values($requests));
            foreach (array_keys($requests) as $position => $i) {
                $results[$i] = self::classify($responses[$position] ?? new GatewayResponse(null, 'No response recorded for this request.'));
            }
        }

        ksort($results);

        return array_values($results);
    }

    public static function classify(GatewayResponse $response): SendResult
    {
        $status = $response->statusCode;
        $reason = '' === $response->reason ? 'no details' : $response->reason;

        return match (true) {
            null === $status => SendResult::transientFailure('No response from push service: '.$reason),
            $status >= 200 && $status < 300 => SendResult::sent($status),
            // The browser unsubscribed or the subscription expired: will never work again.
            404 === $status, 410 === $status => SendResult::deviceGone('Subscription expired or was unsubscribed.', $status),
            413 === $status => SendResult::permanentFailure('Payload too large for the push service.', $status),
            // 400 malformed, 401/403 VAPID rejected (e.g. key mismatch): fix config, retrying will not help.
            400 === $status, 401 === $status, 403 === $status => SendResult::permanentFailure('Rejected by push service: '.$reason, $status),
            429 === $status => SendResult::transientFailure('Rate limited by push service.', $status, $response->retryAfterSeconds),
            $status >= 500 => SendResult::transientFailure('Push service error: '.$reason, $status, $response->retryAfterSeconds),
            default => SendResult::permanentFailure('Unexpected push service response: '.$reason, $status),
        };
    }
}
