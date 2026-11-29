<?php

declare(strict_types=1);

namespace App\Tests\Unit\ClientApp\Domain;

use App\ClientApp\Domain\ApiKey;
use App\Shared\Domain\Exception\InvalidValue;
use PHPUnit\Framework\TestCase;

final class ApiKeyTest extends TestCase
{
    public function testGeneratedKeysAreUniqueAndRoundTrip(): void
    {
        $a = ApiKey::generate();
        $b = ApiKey::generate();

        self::assertNotSame($a->reveal(), $b->reveal());
        self::assertSame($a->hash(), ApiKey::fromString($a->reveal())->hash());
    }

    public function testHashIsSha256Hex(): void
    {
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', ApiKey::generate()->hash());
    }

    public function testRejectsMalformedKey(): void
    {
        $this->expectException(InvalidValue::class);
        ApiKey::fromString('not-a-key');
    }
}
