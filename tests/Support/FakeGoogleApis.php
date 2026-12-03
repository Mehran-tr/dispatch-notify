<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Stands in for oauth2.googleapis.com and fcm.googleapis.com in the test environment
 * (framework.http_client.mock_response_factory). FCM behaviour is picked by the token suffix:
 *   ...gone -> 404 UNREGISTERED    ...flaky -> 503 UNAVAILABLE    anything else -> 200.
 */
final class FakeGoogleApis
{
    /** @var list<array{method: string, url: string, body: string}> */
    public array $requests = [];

    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        $body = \is_string($options['body'] ?? null) ? $options['body'] : '';
        $this->requests[] = ['method' => $method, 'url' => $url, 'body' => $body];

        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            return self::json(['access_token' => 'test-access-token', 'expires_in' => 3599, 'token_type' => 'Bearer']);
        }

        if (str_contains($url, 'fcm.googleapis.com')) {
            $decoded = json_decode($body, true);
            $token = \is_array($decoded) && \is_array($decoded['message'] ?? null) && \is_string($decoded['message']['token'] ?? null) ? $decoded['message']['token'] : '';

            return match (true) {
                str_ends_with($token, 'gone') => self::json(self::error(404, 'NOT_FOUND', 'Requested entity was not found.', 'UNREGISTERED'), 404),
                str_ends_with($token, 'flaky') => self::json(self::error(503, 'UNAVAILABLE', 'The service is currently unavailable.', 'UNAVAILABLE'), 503),
                default => self::json(['name' => 'projects/dispatch-notify-test/messages/0:'.bin2hex(random_bytes(4))]),
            };
        }

        return new MockResponse('Unexpected URL in test: '.$url, ['http_code' => 500]);
    }

    /** @return array<string, mixed> */
    public static function error(int $code, string $status, string $message, string $fcmErrorCode): array
    {
        return ['error' => [
            'code' => $code,
            'message' => $message,
            'status' => $status,
            'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => $fcmErrorCode]],
        ]];
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($data, \JSON_THROW_ON_ERROR), ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]);
    }
}
