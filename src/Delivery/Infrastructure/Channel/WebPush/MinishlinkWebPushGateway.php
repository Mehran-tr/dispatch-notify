<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\WebPush;

use App\Shared\Application\Contract\VapidKeys;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * minishlink/web-push: RFC 8291 payload encryption (aes128gcm) + RFC 8292 VAPID signing.
 *
 * One library client per VAPID key pair (i.e. per tenant), kept for the life of the worker so
 * VAPID JWTs are signed once per push-service audience, not once per message. Requests of a
 * batch are sent concurrently (see sendBatch).
 */
final class MinishlinkWebPushGateway implements WebPushGateway
{
    /** Bounded so a worker serving many tenants doesn't grow without limit. */
    private const int MAX_CLIENTS = 256;
    /** Requests in flight per flush. Push services tolerate this easily; tune with the load test. */
    private const int CONCURRENCY = 50;

    /** @var array<string, WebPush> keyed by VAPID public key */
    private array $clients = [];

    public function __construct(
        #[Autowire(env: 'int:WEB_PUSH_TIMEOUT_SECONDS')]
        private readonly int $timeoutSeconds = 10,
    ) {
    }

    /**
     * Queues the batch per tenant (one library client per VAPID key pair) and flushes each queue
     * with up to CONCURRENCY requests in flight (Guzzle pool). Reports are matched back to
     * requests by endpoint, so the result order never depends on response order.
     */
    /**
     * @param list<WebPushRequest> $requests
     *
     * @return list<GatewayResponse>
     */
    public function sendBatch(array $requests): array
    {
        /** @var array<string, list<int>> $byTenant */
        $byTenant = [];
        foreach ($requests as $i => $request) {
            $byTenant[$request->vapid->publicKey][] = $i;
        }

        /** @var array<int, GatewayResponse> $responses */
        $responses = [];
        foreach ($byTenant as $indices) {
            $client = $this->clientFor($requests[$indices[0]]->vapid);

            /** @var array<string, list<int>> $pending endpoint => request indices, FIFO */
            $pending = [];
            foreach ($indices as $i) {
                $request = $requests[$i];
                $client->queueNotification(
                    Subscription::create([
                        'endpoint' => $request->endpoint,
                        'keys' => ['p256dh' => $request->p256dh, 'auth' => $request->auth],
                        'contentEncoding' => 'aes128gcm',
                    ]),
                    $request->payload,
                    self::options($request),
                );
                $pending[$request->endpoint][] = $i;
            }

            foreach ($client->flush(self::CONCURRENCY) as $report) {
                /** @var MessageSentReport $report */
                $endpoint = $report->getEndpoint();
                if (!isset($pending[$endpoint]) || [] === $pending[$endpoint]) {
                    continue;
                }
                $i = array_shift($pending[$endpoint]);

                $response = $report->getResponse();
                $responses[$i] = new GatewayResponse(
                    $response?->getStatusCode(),
                    $report->getReason(),
                    self::retryAfterSeconds($response?->getHeaderLine('Retry-After') ?? ''),
                );
            }
        }

        $ordered = [];
        foreach (array_keys($requests) as $i) {
            $ordered[] = $responses[$i] ?? new GatewayResponse(null, 'The push library returned no report for this request.');
        }

        return $ordered;
    }

    /** @return array{TTL: int, urgency: string, topic?: string} */
    private static function options(WebPushRequest $request): array
    {
        $options = ['TTL' => $request->ttlSeconds, 'urgency' => $request->urgency];
        if (null !== $request->topic) {
            $options['topic'] = $request->topic;
        }

        return $options;
    }

    /** Retry-After is either delta-seconds or an HTTP date (RFC 9110 §10.2.3). */
    private static function retryAfterSeconds(string $header): ?int
    {
        $header = trim($header);
        if ('' === $header) {
            return null;
        }
        if (ctype_digit($header)) {
            return (int) $header;
        }

        $date = \DateTimeImmutable::createFromFormat(\DATE_RFC7231, $header);

        return false === $date ? null : max(0, $date->getTimestamp() - time());
    }

    private function clientFor(VapidKeys $vapid): WebPush
    {
        if (isset($this->clients[$vapid->publicKey])) {
            return $this->clients[$vapid->publicKey];
        }

        if (\count($this->clients) >= self::MAX_CLIENTS) {
            array_shift($this->clients);
        }

        $client = new WebPush(
            ['VAPID' => ['subject' => $vapid->subject, 'publicKey' => $vapid->publicKey, 'privateKey' => $vapid->privateKey]],
            [],
            $this->timeoutSeconds,
        );
        $client->setReuseVAPIDHeaders(true);

        return $this->clients[$vapid->publicKey] = $client;
    }
}
