<?php

declare(strict_types=1);

namespace App\Shared\Application\Contract;

/** What the recipient's preferences say about sending a notification now. */
final readonly class PreferenceDecision
{
    private function __construct(
        public bool $suppress,
        public ?\DateTimeImmutable $deferUntil,
        public ?string $reason,
    ) {
    }

    public static function deliverNow(): self
    {
        return new self(false, null, null);
    }

    public static function deferUntil(\DateTimeImmutable $until, string $reason): self
    {
        return new self(false, $until, $reason);
    }

    public static function suppress(string $reason): self
    {
        return new self(true, null, $reason);
    }

    public function deliversNow(): bool
    {
        return !$this->suppress && null === $this->deferUntil;
    }
}
