<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Infrastructure;

use App\Delivery\Domain\Channel\PushMessage;
use App\Delivery\Domain\FailureKind;
use App\Delivery\Infrastructure\Channel\WebPush\GatewayResponse;
use App\Delivery\Infrastructure\Channel\WebPush\WebPushSender;
use App\Tests\Support\FakeWebPushGateway;
use App\Tests\Support\PushFixtures;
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

    public function testOnlyHandlesWebPush(): void
    {
        $sender = new WebPushSender(new FakeWebPushGateway());

        self::assertTrue($sender->supports('web_push'));
        self::assertFalse($sender->supports('fcm'));
    }

    public function testMissingKeysFailWithoutCallingThePushService(): void
    {
        $gateway = new FakeWebPushGateway();
        $result = (new WebPushSender($gateway))->send(new PushMessage('web_push', PushFixtures::endpoint(), null, '{}', 60, 'normal', null));

        self::assertSame(FailureKind::Permanent, $result->failure);
        self::assertSame([], $gateway->sent);
    }
}
