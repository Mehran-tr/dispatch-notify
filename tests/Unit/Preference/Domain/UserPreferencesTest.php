<?php

declare(strict_types=1);

namespace App\Tests\Unit\Preference\Domain;

use App\Preference\Domain\PreferencesId;
use App\Preference\Domain\QuietHours;
use App\Preference\Domain\UserPreferences;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\TestCase;

final class UserPreferencesTest extends TestCase
{
    private UserPreferences $preferences;

    protected function setUp(): void
    {
        $this->preferences = UserPreferences::defaultsFor(PreferencesId::generate(), ClientAppId::generate(), UserId::fromString('user-42'), new \DateTimeImmutable('2026-11-29 10:00:00+00:00'));
        // Berlin is UTC+1 in winter: 22:00-07:00 local = 21:00-06:00 UTC.
        $this->preferences->update('Europe/Berlin', QuietHours::between('22:00', '07:00'), ['promo.weekly'], ['bulk'], new \DateTimeImmutable('2026-11-29 10:00:00+00:00'));
    }

    public function testDefaultsDeliverEverything(): void
    {
        $fresh = UserPreferences::defaultsFor(PreferencesId::generate(), ClientAppId::generate(), UserId::fromString('u'), new \DateTimeImmutable());

        self::assertSame('deliver', $fresh->decide('order.shipped', 'transactional', 'normal', new \DateTimeImmutable('2026-11-29 03:00 UTC'))['decision']);
    }

    public function testMutedTypeIsSuppressed(): void
    {
        self::assertSame('suppress', $this->decide('promo.weekly', 'transactional', '2026-11-29 12:00 UTC')['decision']);
    }

    public function testMutedCategoryIsSuppressedEvenDuringTheDay(): void
    {
        self::assertSame('suppress', $this->decide('promo.flash', 'bulk', '2026-11-29 12:00 UTC')['decision']);
    }

    public function testQuietHoursAreEvaluatedInTheUsersTimeZone(): void
    {
        // 21:30 UTC = 22:30 in Berlin -> quiet; deferred to 07:00 Berlin = 06:00 UTC.
        $decision = $this->decide('order.shipped', 'transactional', '2026-11-29 21:30 UTC');

        self::assertSame('defer', $decision['decision']);
        self::assertEquals(new \DateTimeImmutable('2026-11-30 06:00 UTC'), $decision['until']);

        // 20:30 UTC = 21:30 in Berlin -> not yet quiet.
        self::assertSame('deliver', $this->decide('order.shipped', 'transactional', '2026-11-29 20:30 UTC')['decision']);
    }

    public function testHighUrgencyBreaksThroughQuietHours(): void
    {
        self::assertSame('deliver', $this->preferences->decide('auth.otp', 'transactional', 'high', new \DateTimeImmutable('2026-11-29 23:00 UTC'))['decision']);
    }

    public function testRejectsUnknownTimeZone(): void
    {
        $this->expectException(InvalidValue::class);
        $this->preferences->update('Mars/Olympus', null, [], [], new \DateTimeImmutable());
    }

    public function testRejectsUnknownCategory(): void
    {
        $this->expectException(InvalidValue::class);
        $this->preferences->update('UTC', null, [], ['spam'], new \DateTimeImmutable());
    }

    /** @return array{decision: string, until: ?\DateTimeImmutable, reason: ?string} */
    private function decide(string $type, string $category, string $at): array
    {
        return $this->preferences->decide($type, $category, 'normal', new \DateTimeImmutable($at));
    }
}
