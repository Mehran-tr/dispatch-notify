<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\Domain;

use App\Notification\Domain\Content;
use App\Shared\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContentTest extends TestCase
{
    public function testNormalisesInput(): void
    {
        $content = Content::create('  Out for delivery ', ' Driver is 10 min away ', '/orders/42', 'order-42', ['orderId' => 42, 'eta' => '10m']);

        self::assertSame('Out for delivery', $content->title());
        self::assertSame('Driver is 10 min away', $content->body());
        self::assertSame(['orderId' => 42, 'eta' => '10m'], $content->data());
    }

    public function testEmptyOptionalFieldsBecomeNull(): void
    {
        $content = Content::create('Hi', '', '', '');

        self::assertNull($content->url());
        self::assertNull($content->tag());
    }

    /** @param array<array-key, mixed> $data */
    #[DataProvider('invalidContent')]
    public function testRejectsInvalidContent(string $title, ?string $url, ?string $tag, array $data): void
    {
        $this->expectException(InvalidValue::class);
        Content::create($title, 'body', $url, $tag, $data);
    }

    /** @return iterable<string, array{string, ?string, ?string, array<array-key, mixed>}> */
    public static function invalidContent(): iterable
    {
        yield 'blank title' => ['   ', null, null, []];
        yield 'title too long' => [str_repeat('x', Content::TITLE_MAX_LENGTH + 1), null, null, []];
        yield 'http url' => ['t', 'http://example.com', null, []];
        yield 'protocol-relative url' => ['t', '//evil.example.com', null, []];
        yield 'javascript url' => ['t', 'javascript:alert(1)', null, []];
        yield 'tag with spaces' => ['t', null, 'order 42', []];
        yield 'tag too long for a Web Push topic' => ['t', null, str_repeat('a', 33), []];
        yield 'nested data' => ['t', null, null, ['items' => ['a', 'b']]];
        yield 'list instead of map' => ['t', null, null, ['a', 'b']];
    }
}
