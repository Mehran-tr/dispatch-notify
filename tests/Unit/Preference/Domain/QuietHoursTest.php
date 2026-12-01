<?php

declare(strict_types=1);

namespace App\Tests\Unit\Preference\Domain;

use App\Preference\Domain\QuietHours;
use App\Shared\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuietHoursTest extends TestCase
{
    #[DataProvider('overnight')]
    public function testWindowAcrossMidnight(string $time, bool $quiet): void
    {
        $window = QuietHours::between('22:00', '07:00');

        self::assertSame($quiet, $window->contains(new \DateTimeImmutable('2026-11-29 '.$time)));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function overnight(): iterable
    {
        yield 'evening before' => ['21:59', false];
        yield 'start is inclusive' => ['22:00', true];
        yield 'midnight' => ['00:00', true];
        yield 'early morning' => ['06:59', true];
        yield 'end is exclusive' => ['07:00', false];
        yield 'midday' => ['12:00', false];
    }

    public function testDaytimeWindow(): void
    {
        $window = QuietHours::between('13:00', '14:00');

        self::assertTrue($window->contains(new \DateTimeImmutable('2026-11-29 13:30')));
        self::assertFalse($window->contains(new \DateTimeImmutable('2026-11-29 23:00')));
    }

    public function testEndIsTheNextOccurrenceOfTheEndTime(): void
    {
        $window = QuietHours::between('22:00', '07:00');
        $tz = new \DateTimeZone('Europe/Berlin');

        self::assertEquals(new \DateTimeImmutable('2026-11-30 07:00', $tz), $window->endAfter(new \DateTimeImmutable('2026-11-29 23:15', $tz)));
        self::assertEquals(new \DateTimeImmutable('2026-11-29 07:00', $tz), $window->endAfter(new \DateTimeImmutable('2026-11-29 03:00', $tz)));
    }

    public function testRejectsMalformedTimes(): void
    {
        $this->expectException(InvalidValue::class);
        QuietHours::between('25:00', '07:00');
    }

    public function testRejectsEmptyWindow(): void
    {
        $this->expectException(InvalidValue::class);
        QuietHours::between('08:00', '08:00');
    }
}
