<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Infrastructure;

use App\Delivery\Domain\Channel\PushMessage;
use App\Delivery\Domain\FailureKind;
use App\Delivery\Infrastructure\Channel\WebPush\GatewayResponse;
use App\Delivery\Infrastructure\Channel\WebPush\WebPushSender;
use App\Tests\Support\FakeWebPushGateway;
use App\Tests\Support\FixedVapidKeyGenerator;
use App\Tests\Support\PushFixtures;
use App\Tests\Support\StubVapidKeyProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebPushSenderTest extends TestCase
{
    #[DataProvider('responses')]
    public function testClassifiesPushServiceResponses(?int $status, ?FailureKind $expected): void
    {
        $result = WebPushSender::classify(new GatewayResponse($status, 'details'));

        self::assertSame($expected, $result->failure);
        self::assertSame($status, $result->providerStatus);
    }

    /** @return iterable<string, array{?int, ?FailureKind}> */
    public static function responses(): iterable
    {
        yield '201 created' => [201, null];
        yield '404 not found' => [404, FailureKind::Permanent];
        yield '410 gone' => [410, FailureKind::Permanent];
        yield '413 too large' => [413, FailureKind::Permanent];
        yield '403 VAPID mismatch' => [403, FailureKind::Permanent];
        yield '429 rate limited' => [429, FailureKind::Transient];
        yield '500 server error' => [500, FailureKind::Transient];
        yield '503 unavailable' => [503, FailureKind::Transient];
        yield 'no response' => [null, FailureKind::Transient];
    }

    public function testGoneSubscriptionsAreFlaggedForDeactivation(): void
    {
        self::assertTrue(WebPushSender::classify(new GatewayResponse(410))->deviceGone);
        self::assertTrue(WebPushSender::classify(new GatewayResponse(404))->deviceGone);
        self::assertFalse(WebPushSender::classify(new GatewayResponse(413))->deviceGone, 'payload problem, device is fine');
    }

    public function testRetryAfterIsPassedOnForRateLimits(): void
    {
        self::assertSame(30, WebPushSender::classify(new GatewayResponse(429, 'slow down', 30))->retryAfterSeconds);
    }

    public function testOnlyHandlesWebPush(): void
    {
        $sender = new WebPushSender(new FakeWebPushGateway(), new StubVapidKeyProvider());

        self::assertTrue($sender->supports('web_push'));
        self::assertFalse($sender->supports('fcm'));
    }

    public function testMissingKeysFailWithoutCallingThePushService(): void
    {
        $gateway = new FakeWebPushGateway();
        $result = (new WebPushSender($gateway, new StubVapidKeyProvider()))->send($this->message(credentials: null));

        self::assertSame(FailureKind::Permanent, $result->failure);
        self::assertSame([], $gateway->sent);
    }

    public function testSignsWithTheClientAppsVapidKeys(): void
    {
        $gateway = new FakeWebPushGateway();
        (new WebPushSender($gateway, new StubVapidKeyProvider()))->send($this->message());

        self::assertSame(FixedVapidKeyGenerator::PUBLIC_KEY, $gateway->sent[0]->vapid->publicKey);
    }

    public function testAppWithoutVapidKeysFailsPermanently(): void
    {
        $gateway = new FakeWebPushGateway();
        $result = (new WebPushSender($gateway, new StubVapidKeyProvider(configured: false)))->send($this->message());

        self::assertSame(FailureKind::Permanent, $result->failure);
        self::assertSame([], $gateway->sent);
    }

    /** @param array<string, string>|null $credentials */
    private function message(?array $credentials = ['p256dh' => PushFixtures::P256DH, 'auth' => PushFixtures::AUTH]): PushMessage
    {
        return new PushMessage('web_push', PushFixtures::endpoint(), $credentials, '{}', 60, 'normal', null, '0192f0c1-0000-7000-8000-00000000c11e');
    }
}
