<?php

declare(strict_types=1);

namespace App\Tests\Unit\Delivery\Infrastructure\Fcm;

use App\Delivery\Domain\Channel\PushMessage;
use App\Delivery\Infrastructure\Channel\Fcm\FcmMessage;
use PHPUnit\Framework\TestCase;

final class FcmMessageTest extends TestCase
{
    private const string PAYLOAD = '{"id":"0193a1b2-0000-7000-8000-000000000001","type":"order.shipped","title":"Your order is on its way","body":"Driver arrives in 20 minutes.","url":"/orders/42","tag":"order-42","data":{"orderId":42}}';

    public function testMapsTheNotificationForAndroidAndIos(): void
    {
        $now = new \DateTimeImmutable('@1764670000');
        $body = FcmMessage::from(new PushMessage('fcm', 'fcm-token-1', null, self::PAYLOAD, 1800, 'high', 'order-42', 'app'), $now);
        $message = $body['message'];

        self::assertSame('fcm-token-1', $message['token']);
        self::assertSame(['title' => 'Your order is on its way', 'body' => 'Driver arrives in 20 minutes.'], $message['notification']);
        self::assertSame(['ttl' => '1800s', 'priority' => 'HIGH', 'collapse_key' => 'order-42', 'notification' => ['tag' => 'order-42']], $message['android']);
        self::assertIsArray($message['apns']);
        self::assertIsArray($message['apns']['headers']);
        self::assertSame(['apns-priority' => '10', 'apns-expiration' => '1764671800', 'apns-collapse-id' => 'order-42'], $message['apns']['headers']);
    }

    public function testDataValuesAreAllStrings(): void
    {
        $data = FcmMessage::from(new PushMessage('fcm', 't', null, self::PAYLOAD, 60, 'normal', null, 'app'), new \DateTimeImmutable())['message']['data'];

        self::assertSame([
            'notificationId' => '0193a1b2-0000-7000-8000-000000000001',
            'type' => 'order.shipped',
            'url' => '/orders/42',
            'data' => '{"orderId":42}',
        ], $data, 'FCM rejects non-string data values; no tag key without a topic');
    }

    public function testNormalUrgencyIsNotHighPriority(): void
    {
        $message = FcmMessage::from(new PushMessage('fcm', 't', null, self::PAYLOAD, 60, 'normal', null, 'app'), new \DateTimeImmutable())['message'];
        self::assertIsArray($message['android']);
        self::assertIsArray($message['apns']);
        self::assertIsArray($message['apns']['headers']);

        self::assertSame('NORMAL', $message['android']['priority']);
        self::assertSame('5', $message['apns']['headers']['apns-priority']);
        self::assertArrayNotHasKey('collapse_key', $message['android']);
    }
}
