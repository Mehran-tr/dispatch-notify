<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\WebPush;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * minishlink/web-push: RFC 8291 payload encryption (aes128gcm) + RFC 8292 VAPID signing.
 *
 * v0.2 uses one VAPID key pair per deployment (see ADR-0005); per-client-app keys come later.
 * The client is built lazily so the app boots even when VAPID is not configured (e.g. API-only nodes).
 */
final class MinishlinkWebPushGateway implements WebPushGateway
{
    private ?WebPush $client = null;

    public function __construct(
        #[Autowire(env: 'VAPID_SUBJECT')]
        private readonly string $subject,
        #[Autowire(env: 'VAPID_PUBLIC_KEY')]
        private readonly string $publicKey,
        #[Autowire(env: 'VAPID_PRIVATE_KEY')]
        #[\SensitiveParameter]
        private readonly string $privateKey,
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

        $report = $this->client()->sendOneNotification(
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

    private function client(): WebPush
    {
        if ('' === $this->publicKey || '' === $this->privateKey) {
            throw new \LogicException('Web Push is not configured: set VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY (make vapid).');
        }

        if (null === $this->client) {
            $this->client = new WebPush(
                ['VAPID' => ['subject' => $this->subject, 'publicKey' => $this->publicKey, 'privateKey' => $this->privateKey]],
                [],
                $this->timeoutSeconds,
            );
            // Long-running workers: sign the VAPID JWT once per audience instead of per message.
            $this->client->setReuseVAPIDHeaders(true);
        }

        return $this->client;
    }
}
