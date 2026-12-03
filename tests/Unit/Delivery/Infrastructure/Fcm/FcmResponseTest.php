<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Infrastructure\Fcm;

use App\Delivery\Domain\FailureKind;
use App\Delivery\Infrastructure\Channel\Fcm\FcmResponse;
use App\Tests\Support\FakeGoogleApis;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FcmResponseTest extends TestCase
{
    /** @param array<string, mixed> $body */
    #[DataProvider('responses')]
    public function testMapsTheFcmErrorModel(?int $status, array $body, ?FailureKind $failure, bool $deviceGone): void
    {
        $result = FcmResponse::classify($status, $body);

        self::assertSame($failure, $result->failure);
        self::assertSame($deviceGone, $result->deviceGone);
    }

    /** @return iterable<string, array{?int, array<string, mixed>, ?FailureKind, bool}> */
    public static function responses(): iterable
    {
        yield '200 sent' => [200, ['name' => 'projects/p/messages/1'], null, false];
        yield '404 UNREGISTERED: app uninstalled' => [404, FakeGoogleApis::error(404, 'NOT_FOUND', 'Requested entity was not found.', 'UNREGISTERED'), FailureKind::Permanent, true];
        yield '400 invalid registration token' => [400, FakeGoogleApis::error(400, 'INVALID_ARGUMENT', 'The registration token is not a valid FCM registration token', 'INVALID_ARGUMENT'), FailureKind::Permanent, true];
        yield '400 other invalid argument: our bug, device fine' => [400, FakeGoogleApis::error(400, 'INVALID_ARGUMENT', 'Invalid value at message.android.ttl', 'INVALID_ARGUMENT'), FailureKind::Permanent, false];
        yield '403 SENDER_ID_MISMATCH: config' => [403, FakeGoogleApis::error(403, 'PERMISSION_DENIED', 'SenderId mismatch', 'SENDER_ID_MISMATCH'), FailureKind::Permanent, false];
        yield '401 APNs auth error: config' => [401, FakeGoogleApis::error(401, 'UNAUTHENTICATED', 'Auth error from APNS', 'THIRD_PARTY_AUTH_ERROR'), FailureKind::Permanent, false];
        yield '401 expired access token: retry' => [401, ['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED', 'message' => 'Request had invalid authentication credentials.']], FailureKind::Transient, false];
        yield '429 quota' => [429, FakeGoogleApis::error(429, 'RESOURCE_EXHAUSTED', 'Quota exceeded', 'QUOTA_EXCEEDED'), FailureKind::Transient, false];
        yield '503 unavailable' => [503, FakeGoogleApis::error(503, 'UNAVAILABLE', 'Unavailable', 'UNAVAILABLE'), FailureKind::Transient, false];
        yield '500 without a body' => [500, [], FailureKind::Transient, false];
        yield 'no response' => [null, [], FailureKind::Transient, false];
    }

    public function testRetryAfterIsKeptForQuotaErrors(): void
    {
        self::assertSame(42, FcmResponse::classify(429, FakeGoogleApis::error(429, 'RESOURCE_EXHAUSTED', 'Quota', 'QUOTA_EXCEEDED'), 42)->retryAfterSeconds);
    }
}
