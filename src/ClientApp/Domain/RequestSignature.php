<?php

declare(strict_types=1);

namespace App\ClientApp\Domain;

/**
 * HMAC-SHA256 request signature, so a leaked API key alone cannot send notifications, and a
 * captured request cannot be modified or replayed outside a short window.
 *
 *   X-Signature-Timestamp: 1764420000
 *   X-Signature:           v1=hex(HMAC_SHA256(secret, timestamp \n METHOD \n /path?query \n hex(SHA256(body))))
 *
 * Hashing the body first keeps the signed string small and lets clients stream large bodies.
 */
final class RequestSignature
{
    public const string VERSION = 'v1';
    public const int TOLERANCE_SECONDS = 300;

    public static function compute(#[\SensitiveParameter] string $secret, int $timestamp, string $method, string $pathAndQuery, string $body): string
    {
        $canonical = implode("\n", [$timestamp, strtoupper($method), $pathAndQuery, hash('sha256', $body)]);

        return self::VERSION.'='.hash_hmac('sha256', $canonical, $secret);
    }

    public static function matches(#[\SensitiveParameter] string $secret, string $signature, int $timestamp, string $method, string $pathAndQuery, string $body): bool
    {
        return hash_equals(self::compute($secret, $timestamp, $method, $pathAndQuery, $body), $signature);
    }

    public static function isFresh(int $timestamp, \DateTimeImmutable $now): bool
    {
        return abs($now->getTimestamp() - $timestamp) <= self::TOLERANCE_SECONDS;
    }
}
