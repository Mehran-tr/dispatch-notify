<?php

declare(strict_types=1);

namespace App\Tests\Support;

/** Realistic Web Push subscription values (format-valid, not tied to a real browser). */
final class PushFixtures
{
    public const string P256DH = 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM';
    public const string AUTH = 'tBHItJI5svbpez7KI4CCXg';

    public static function endpoint(string $suffix = 'abc123'): string
    {
        return 'https://fcm.googleapis.com/fcm/send/'.$suffix;
    }

    /** @return array{p256dh: string, auth: string} */
    public static function keys(): array
    {
        return ['p256dh' => self::P256DH, 'auth' => self::AUTH];
    }
}
