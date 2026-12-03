<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\Fcm;

use App\Delivery\Domain\Channel\SendResult;

/**
 * FCM HTTP v1 error model → SendResult. FCM puts the precise reason in
 * error.details[].errorCode (google.firebase.fcm.v1.FcmError), the HTTP status only hints.
 */
final class FcmResponse
{
    /** @param array<array-key, mixed> $body decoded JSON response (may be empty) */
    public static function classify(?int $status, array $body, ?int $retryAfterSeconds = null): SendResult
    {
        if (null === $status) {
            return SendResult::transientFailure('No response from FCM.');
        }
        if ($status >= 200 && $status < 300) {
            return SendResult::sent($status);
        }

        $error = \is_array($body['error'] ?? null) ? $body['error'] : [];
        $message = \is_string($error['message'] ?? null) ? $error['message'] : 'no details';
        $code = self::errorCode($error) ?? (\is_string($error['status'] ?? null) ? $error['status'] : null);

        return match (true) {
            // The app was uninstalled or the token rotated: this token is dead for good.
            'UNREGISTERED' === $code, 404 === $status => SendResult::deviceGone('FCM: token unregistered.', $status),
            'INVALID_ARGUMENT' === $code && str_contains(strtolower($message), 'registration token') => SendResult::deviceGone('FCM: invalid registration token.', $status),
            'QUOTA_EXCEEDED' === $code, 429 === $status => SendResult::transientFailure('FCM: quota exceeded.', $status, $retryAfterSeconds),
            'UNAVAILABLE' === $code, 'INTERNAL' === $code, $status >= 500 => SendResult::transientFailure('FCM: '.$message, $status, $retryAfterSeconds),
            // Expired access token: the sender drops it, the retry fetches a new one.
            401 === $status && 'THIRD_PARTY_AUTH_ERROR' !== $code => SendResult::transientFailure('FCM: access token rejected, refreshing.', $status),
            // SENDER_ID_MISMATCH, THIRD_PARTY_AUTH_ERROR (APNs certificate), malformed message: fix config or code.
            default => SendResult::permanentFailure(\sprintf('FCM %s: %s', $code ?? (string) $status, $message), $status),
        };
    }

    /** @param array<array-key, mixed> $error */
    private static function errorCode(array $error): ?string
    {
        foreach (\is_array($error['details'] ?? null) ? $error['details'] : [] as $detail) {
            if (\is_array($detail) && \is_string($detail['errorCode'] ?? null)) {
                return $detail['errorCode'];
            }
        }

        return null;
    }
}
