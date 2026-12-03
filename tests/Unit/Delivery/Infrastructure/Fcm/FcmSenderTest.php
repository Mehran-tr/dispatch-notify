<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Infrastructure\Fcm;

use App\Delivery\Domain\Channel\PushMessage;
use App\Delivery\Infrastructure\Channel\Fcm\FcmAccessTokens;
use App\Delivery\Infrastructure\Channel\Fcm\FcmSender;
use App\Shared\Application\Contract\FcmCredentials;
use App\Shared\Application\Contract\FcmCredentialsProvider;
use App\Shared\Domain\ClientAppId;
use App\Tests\Support\FakeGoogleApis;
use App\Tests\Support\TestServiceAccount;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;

final class FcmSenderTest extends TestCase
{
    private FakeGoogleApis $google;
    private string $appId;

    protected function setUp(): void
    {
        $this->google = new FakeGoogleApis();
        $this->appId = ClientAppId::generate()->toString();
    }

    public function testBatchResultsKeepTheInputOrder(): void
    {
        $results = $this->sender()->sendBatch([$this->message('tok-ok'), $this->message('tok-gone'), $this->message('tok-flaky')]);

        self::assertCount(3, $results);
        self::assertTrue($results[0]->isSent());
        self::assertTrue($results[1]->deviceGone);
        self::assertSame(503, $results[2]->providerStatus);
        self::assertFalse($results[2]->deviceGone);
    }

    public function testOneAccessTokenServesTheWholeBatchAndTheProjectIsInTheUrl(): void
    {
        $this->sender()->sendBatch([$this->message('a'), $this->message('b')]);

        $urls = array_column($this->google->requests, 'url');
        self::assertCount(1, array_filter($urls, static fn (string $u): bool => str_contains($u, 'oauth2')));
        self::assertCount(2, array_filter($urls, static fn (string $u): bool => str_contains($u, '/v1/projects/acme-delivery-prod/messages:send')));
    }

    public function testAppWithoutCredentialsFailsPermanentlyWithoutCallingGoogle(): void
    {
        $result = $this->sender(configured: false)->send($this->message('tok'));

        self::assertFalse($result->isSent());
        self::assertSame([], $this->google->requests);
    }

    public function testSupportsOnlyFcm(): void
    {
        self::assertTrue($this->sender()->supports('fcm'));
        self::assertFalse($this->sender()->supports('web_push'));
    }

    private function sender(bool $configured = true): FcmSender
    {
        $credentials = $configured ? TestServiceAccount::credentials() : null;
        $provider = new class($credentials) implements FcmCredentialsProvider {
            public function __construct(private readonly ?FcmCredentials $credentials)
            {
            }

            public function forClientApp(ClientAppId $clientAppId): ?FcmCredentials
            {
                return $this->credentials;
            }
        };
        $http = new MockHttpClient($this->google);
        $clock = new MockClock();

        return new FcmSender($http, $provider, new FcmAccessTokens($http, $clock), $clock);
    }

    private function message(string $token): PushMessage
    {
        return new PushMessage('fcm', $token, null, '{"id":"n1","title":"Hi","body":"There"}', 60, 'normal', null, $this->appId);
    }
}
