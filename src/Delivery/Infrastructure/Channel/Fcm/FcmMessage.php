<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\Fcm;

use App\Delivery\Domain\Channel\PushMessage;

/**
 * Maps our channel-neutral payload onto an FCM HTTP v1 message:
 * - `notification` (title/body) so Android and iOS show it even when the app is not running;
 * - `data` (string values only, an FCM rule) so the app can deep-link (url, ids, custom data);
 * - per-platform delivery options from TTL, urgency and topic (collapse key).
 */
final class FcmMessage
{
    /** @return array{message: array<string, mixed>} */
    public static function from(PushMessage $message, \DateTimeImmutable $now): array
    {
        $payload = json_decode($message->payload, true);
        $payload = \is_array($payload) ? $payload : [];
        $high = 'high' === $message->urgency;

        $data = array_filter([
            'notificationId' => self::string($payload['id'] ?? null),
            'type' => self::string($payload['type'] ?? null),
            'url' => self::string($payload['url'] ?? null),
            'tag' => $message->topic,
            'data' => isset($payload['data']) && \is_array($payload['data']) && [] !== $payload['data']
                ? json_encode($payload['data'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)
                : null,
        ], static fn (?string $v): bool => null !== $v && '' !== $v);

        $android = ['ttl' => $message->ttlSeconds.'s', 'priority' => $high ? 'HIGH' : 'NORMAL'];
        $apnsHeaders = [
            'apns-priority' => $high ? '10' : '5',
            'apns-expiration' => (string) ($now->getTimestamp() + $message->ttlSeconds),
        ];
        if (null !== $message->topic) {
            $android['collapse_key'] = $message->topic;
            $android['notification'] = ['tag' => $message->topic];
            $apnsHeaders['apns-collapse-id'] = $message->topic;
        }

        return ['message' => [
            'token' => $message->address,
            'notification' => [
                'title' => self::string($payload['title'] ?? null) ?? '',
                'body' => self::string($payload['body'] ?? null) ?? '',
            ],
            'data' => $data,
            'android' => $android,
            'apns' => ['headers' => $apnsHeaders],
        ]];
    }

    private static function string(mixed $value): ?string
    {
        return \is_scalar($value) ? (string) $value : null;
    }
}
