<?php

declare(strict_types=1);

namespace App\Tests\Unit\Subscription\Domain;

use App\Shared\Domain\Exception\InvalidValue;
use App\Subscription\Domain\Channel;
use App\Subscription\Domain\FcmAddress;
use App\Subscription\Domain\PushAddressFactory;
use App\Subscription\Domain\WebPushAddress;
use App\Tests\Support\PushFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PushAddressTest extends TestCase
{
    public function testBuildsWebPushAddressWithCredentials(): void
    {
        $address = PushAddressFactory::create('web_push', PushFixtures::endpoint(), PushFixtures::keys());

        self::assertInstanceOf(WebPushAddress::class, $address);
        self::assertSame(Channel::WebPush, $address->channel());
        self::assertSame(PushFixtures::keys(), $address->credentials());
        self::assertSame(64, \strlen($address->fingerprint()));
    }

    public function testBuildsFcmAddressWithoutCredentials(): void
    {
        $address = PushAddressFactory::create('fcm', 'dQw4w9WgXcQ:APA91bH-token_value');

        self::assertInstanceOf(FcmAddress::class, $address);
        self::assertNull($address->credentials());
    }

    public function testSameValueOnDifferentChannelsHasDifferentFingerprint(): void
    {
        $token = 'abc';
        self::assertNotSame(FcmAddress::from($token)->fingerprint(), hash('sha256', 'web_push|'.$token));
    }

    /** @param array<string, string> $keys */
    #[DataProvider('invalidWebPush')]
    public function testRejectsInvalidWebPush(string $endpoint, array $keys): void
    {
        $this->expectException(InvalidValue::class);
        PushAddressFactory::create('web_push', $endpoint, $keys);
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function invalidWebPush(): iterable
    {
        yield 'plain http endpoint' => ['http://push.example.com/x', PushFixtures::keys()];
        yield 'not a url' => ['nonsense', PushFixtures::keys()];
        yield 'missing keys' => [PushFixtures::endpoint(), []];
        yield 'bad p256dh' => [PushFixtures::endpoint(), ['p256dh' => 'short', 'auth' => PushFixtures::AUTH]];
        yield 'non-base64 auth' => [PushFixtures::endpoint(), ['p256dh' => PushFixtures::P256DH, 'auth' => 'has spaces in it!!!!']];
    }

    public function testRejectsUnknownChannel(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('Unknown channel "sms"');
        PushAddressFactory::create('sms', '+491234567');
    }
}
