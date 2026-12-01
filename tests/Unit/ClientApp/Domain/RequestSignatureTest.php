<?php

declare(strict_types=1);

namespace App\Tests\Unit\ClientApp\Domain;

use App\ClientApp\Domain\RequestSignature;
use PHPUnit\Framework\TestCase;

final class RequestSignatureTest extends TestCase
{
    private const string SECRET = 'dn_sig_test-secret';

    public function testSignatureMatchesTheDocumentedCanonicalForm(): void
    {
        $body = '{"userId":"user-42"}';
        $expected = 'v1='.hash_hmac('sha256', "1764420000\nPOST\n/v1/notifications\n".hash('sha256', $body), self::SECRET);

        self::assertSame($expected, RequestSignature::compute(self::SECRET, 1764420000, 'post', '/v1/notifications', $body));
    }

    public function testAnyTamperingBreaksTheSignature(): void
    {
        $signature = RequestSignature::compute(self::SECRET, 1764420000, 'POST', '/v1/notifications', '{"a":1}');

        self::assertTrue(RequestSignature::matches(self::SECRET, $signature, 1764420000, 'POST', '/v1/notifications', '{"a":1}'));
        self::assertFalse(RequestSignature::matches(self::SECRET, $signature, 1764420000, 'POST', '/v1/notifications', '{"a":2}'), 'body');
        self::assertFalse(RequestSignature::matches(self::SECRET, $signature, 1764420001, 'POST', '/v1/notifications', '{"a":1}'), 'timestamp');
        self::assertFalse(RequestSignature::matches(self::SECRET, $signature, 1764420000, 'DELETE', '/v1/notifications', '{"a":1}'), 'method');
        self::assertFalse(RequestSignature::matches('other-secret', $signature, 1764420000, 'POST', '/v1/notifications', '{"a":1}'), 'secret');
    }

    public function testFreshnessWindow(): void
    {
        $now = new \DateTimeImmutable('@1764420000');

        self::assertTrue(RequestSignature::isFresh(1764420000 - 300, $now));
        self::assertFalse(RequestSignature::isFresh(1764420000 - 301, $now));
        self::assertFalse(RequestSignature::isFresh(1764420000 + 301, $now), 'clock far ahead');
    }
}
