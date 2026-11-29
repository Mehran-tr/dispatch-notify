<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserIdTest extends TestCase
{
    #[DataProvider('validIds')]
    public function testAcceptsCommonExternalIdFormats(string $value): void
    {
        self::assertSame($value, UserId::fromString($value)->toString());
    }

    /** @return iterable<string, array{string}> */
    public static function validIds(): iterable
    {
        yield 'numeric' => ['42'];
        yield 'uuid' => ['0192f0c1-7c2e-7c4a-9d6e-3f1a2b3c4d5e'];
        yield 'prefixed' => ['user:42'];
        yield 'email' => ['jane.doe@example.com'];
    }

    #[DataProvider('invalidIds')]
    public function testRejectsInvalidIds(string $value): void
    {
        $this->expectException(InvalidValue::class);
        UserId::fromString($value);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidIds(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['jane doe'];
        yield 'too long' => [str_repeat('a', UserId::MAX_LENGTH + 1)];
        yield 'path traversal' => ['../admin'];
    }
}
