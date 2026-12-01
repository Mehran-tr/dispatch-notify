<?php

declare(strict_types=1);

namespace App\Tests\Unit\ClientApp\Infrastructure;

use App\ClientApp\Infrastructure\Crypto\SodiumSecretCipher;
use PHPUnit\Framework\TestCase;

final class SodiumSecretCipherTest extends TestCase
{
    public function testRoundTripWithARandomNonce(): void
    {
        $cipher = new SodiumSecretCipher(base64_encode(random_bytes(32)));

        $a = $cipher->encrypt('top secret');
        $b = $cipher->encrypt('top secret');

        self::assertStringStartsWith('v1:', $a);
        self::assertNotSame($a, $b, 'same plaintext, different ciphertext');
        self::assertStringNotContainsString('top secret', $a);
        self::assertSame('top secret', $cipher->decrypt($a));
    }

    public function testTamperedCiphertextIsRejected(): void
    {
        $cipher = new SodiumSecretCipher(base64_encode(random_bytes(32)));
        $raw = (string) base64_decode(substr($cipher->encrypt('top secret'), 3), true);
        $lastByte = \strlen($raw) - 1;
        $raw[$lastByte] = \chr(\ord($raw[$lastByte]) ^ 1);

        $this->expectException(\RuntimeException::class);
        $cipher->decrypt('v1:'.base64_encode($raw));
    }

    public function testWrongKeyCannotDecrypt(): void
    {
        $ciphertext = (new SodiumSecretCipher(base64_encode(random_bytes(32))))->encrypt('top secret');

        $this->expectException(\RuntimeException::class);
        (new SodiumSecretCipher(base64_encode(random_bytes(32))))->decrypt($ciphertext);
    }

    public function testMisconfiguredKeyIsAClearError(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('APP_ENCRYPTION_KEY');
        (new SodiumSecretCipher('too-short'))->encrypt('x');
    }
}
