<?php

declare(strict_types=1);

namespace App\Preference\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/**
 * A daily window in the user's local time, e.g. 22:00-07:00 (crossing midnight is allowed).
 * Start is inclusive, end is exclusive. All arithmetic happens in the user's time zone, so
 * daylight-saving changes move the window together with the user's clock.
 */
final readonly class QuietHours
{
    private function __construct(
        private int $startMinute,
        private int $endMinute,
    ) {
    }

    public static function between(string $start, string $end): self
    {
        $startMinute = self::minuteOfDay($start, 'start');
        $endMinute = self::minuteOfDay($end, 'end');
        if ($startMinute === $endMinute) {
            throw InvalidValue::because('Quiet hours start and end must differ.');
        }

        return new self($startMinute, $endMinute);
    }

    /** @param \DateTimeImmutable $local a time already converted to the user's time zone */
    public function contains(\DateTimeImmutable $local): bool
    {
        $minute = (int) $local->format('G') * 60 + (int) $local->format('i');

        return $this->startMinute < $this->endMinute
            ? $minute >= $this->startMinute && $minute < $this->endMinute
            : $minute >= $this->startMinute || $minute < $this->endMinute; // crosses midnight
    }

    /** First moment after $local at which the window is over (same time zone as $local). */
    public function endAfter(\DateTimeImmutable $local): \DateTimeImmutable
    {
        $end = $local->setTime(intdiv($this->endMinute, 60), $this->endMinute % 60);

        return $end > $local ? $end : $end->modify('+1 day');
    }

    public function start(): string
    {
        return self::format($this->startMinute);
    }

    public function end(): string
    {
        return self::format($this->endMinute);
    }

    private static function minuteOfDay(string $time, string $field): int
    {
        if (1 !== preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m)) {
            throw InvalidValue::because(\sprintf('Quiet hours %s must be HH:MM (24h), got "%s".', $field, $time));
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    private static function format(int $minute): string
    {
        return \sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
