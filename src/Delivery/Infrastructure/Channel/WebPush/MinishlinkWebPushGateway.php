<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\WebPush;

use App\Shared\Application\Contract\VapidKeys;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * minishlink/web-push: RFC 8291 payload encryption (aes128gcm) + RFC 8292 VAPID signing.
 *
 * One library client per VAPID key pair (i.e. per tenant), kept for the life of the worker so
 * VAPID JWTs are signed once per push-service audience, not once per message.
 */
final class MinishlinkWebPushGateway implements WebPushGateway
{
    /** Bounded so a worker serving many tenants doesn't grow without limit. */
    private const int MAX_CLIENTS = 256;

    /** @var array<string, WebPush> keyed by VAPID public key */
    private array $clients = [];

    public function __construct(
        #[Autowire(env: 'int:WEB_PUSH_TIMEOUT_SECONDS')]
        private readonly int $timeoutSeconds = 10,
    ) {
    }

    public function send(WebPushRequest $request): GatewayResponse
    {
        $options = ['TTL' => $request->ttlSeconds, 'urgency' => $request->urgency];
        if (null !== $request->topic) {
            $options['topic'] = $request->topic;
        }

        $report = $this->clientFor($request->vapid)->sendOneNotification(
            Subscription::create([
                'endpoint' => $request->endpoint,
                'keys' => ['p256dh' => $request->p256dh, 'auth' => $request->auth],
                'contentEncoding' => 'aes128gcm',
            ]),
            $request->payload,
            $options,
        );

        $response = $report->getResponse();

        return new GatewayResponse(
            $response?->getStatusCode(),
            $report->getReason(),
            self::retryAfterSeconds($response?->getHeaderLine('Retry-After') ?? ''),
        );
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
