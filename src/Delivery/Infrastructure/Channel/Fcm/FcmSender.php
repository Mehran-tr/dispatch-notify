<?php

declare(strict_types=1);

namespace App\Delivery\Infrastructure\Channel\Fcm;

use App\Delivery\Domain\Channel\ChannelSender;
use App\Delivery\Domain\Channel\PushMessage;
use App\Delivery\Domain\Channel\SendResult;
use App\Shared\Application\Contract\FcmCredentials;
use App\Shared\Application\Contract\FcmCredentialsProvider;
use App\Shared\Domain\ClientAppId;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Firebase Cloud Messaging (Android, and iOS through FCM) via the HTTP v1 API.
 *
 * The second channel, and the proof of ADR-0005's claim: adding it touched no domain or
 * application code. It is one ChannelSender, auto-registered by its interface tag.
 *
 * Concurrency comes from Symfony HttpClient: all requests of a batch are started before the
 * first response is read, so they are in flight together (HTTP/2 multiplexing where available).
 */
final readonly class FcmSender implements ChannelSender
{
    public const string CHANNEL = 'fcm';
    private const string ENDPOINT = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';

    public function __construct(
        private HttpClientInterface $httpClient,
        private FcmCredentialsProvider $credentials,
        private FcmAccessTokens $tokens,
        private ClockInterface $clock,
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
        /** @var array<int, array{ResponseInterface, FcmCredentials}> $inFlight */
        $inFlight = [];
        $now = $this->clock->now();

        // 1. Start every request without waiting for any response.
        foreach ($messages as $i => $message) {
            $credentials = $this->credentials->forClientApp(ClientAppId::fromString($message->clientAppId));
            if (null === $credentials) {
                $results[$i] = SendResult::permanentFailure('FCM is not configured for this client app (app:client-app:configure-fcm).');
                continue;
            }

            try {
                $inFlight[$i] = [
                    $this->httpClient->request('POST', \sprintf(self::ENDPOINT, $credentials->projectId), [
                        'auth_bearer' => $this->tokens->for($credentials),
                        'json' => FcmMessage::from($message, $now),
                        'timeout' => 10,
                    ]),
                    $credentials,
                ];
            } catch (\Throwable $e) {
                $results[$i] = SendResult::transientFailure('FCM authentication failed: '.$e->getMessage());
            }
        }

        // 2. Collect the responses; they arrive concurrently.
        foreach ($inFlight as $i => [$response, $credentials]) {
            $results[$i] = $this->resultOf($response, $credentials);
        }

        ksort($results);

        return array_values($results);
    }

    private function resultOf(ResponseInterface $response, FcmCredentials $credentials): SendResult
    {
        try {
            $status = $response->getStatusCode();
            $body = $response->toArray(false);
            $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? null;
        } catch (HttpClientException $e) {
            return SendResult::transientFailure('FCM request failed: '.$e->getMessage());
        }

        if (401 === $status) {
            $this->tokens->forget($credentials);
        }

        return FcmResponse::classify($status, $body, is_numeric($retryAfter) ? (int) $retryAfter : null);
    }
}
