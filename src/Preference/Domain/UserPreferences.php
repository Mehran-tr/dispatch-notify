<?php

declare(strict_types=1);

namespace App\Preference\Domain;

use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\UserId;

/**
 * What a user wants to receive, and when. Set by the client app on the user's behalf
 * (usually from its own settings screen).
 *
 * Not final: Doctrine may need to proxy it.
 */
class UserPreferences
{
    public const int MAX_MUTED_TYPES = 50;
    /** Must match the Notification module's categories (a public API value, not an import). */
    public const array CATEGORIES = ['transactional', 'bulk'];
    /** "high" urgency (OTP codes, "your driver is here") is allowed to break through quiet hours. */
    public const string BYPASSES_QUIET_HOURS = 'high';

    private string $timezone;
    private ?string $quietStart = null;
    private ?string $quietEnd = null;
    /** @var list<string> */
    private array $mutedTypes = [];
    /** @var list<string> */
    private array $mutedCategories = [];
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        private PreferencesId $id,
        private ClientAppId $clientAppId,
        private UserId $userId,
        \DateTimeImmutable $now,
    ) {
        $this->timezone = 'UTC';
        $this->updatedAt = $now;
    }

    public static function defaultsFor(PreferencesId $id, ClientAppId $clientAppId, UserId $userId, \DateTimeImmutable $now): self
    {
        return new self($id, $clientAppId, $userId, $now);
    }

    /**
     * Replaces all preferences (PUT semantics).
     *
     * @param list<string> $mutedTypes
     * @param list<string> $mutedCategories
     */
    public function update(string $timezone, ?QuietHours $quietHours, array $mutedTypes, array $mutedCategories, \DateTimeImmutable $now): void
    {
        try {
            new \DateTimeZone($timezone);
        } catch (\Exception) {
            throw InvalidValue::because(\sprintf('Unknown time zone "%s"; use an IANA name such as "Europe/Berlin".', $timezone));
        }

        $mutedTypes = array_values(array_unique($mutedTypes));
        if (\count($mutedTypes) > self::MAX_MUTED_TYPES) {
            throw InvalidValue::because(\sprintf('At most %d muted types.', self::MAX_MUTED_TYPES));
        }
        foreach ($mutedTypes as $type) {
            if (1 !== preg_match('/^[a-z0-9][a-z0-9_.\-]{0,63}$/', $type)) {
                throw InvalidValue::because(\sprintf('"%s" is not a valid notification type.', $type));
            }
        }

        $mutedCategories = array_values(array_unique($mutedCategories));
        foreach ($mutedCategories as $category) {
            if (!\in_array($category, self::CATEGORIES, true)) {
                throw InvalidValue::because(\sprintf('Unknown category "%s". Supported: %s.', $category, implode(', ', self::CATEGORIES)));
            }
        }

        $this->timezone = $timezone;
        $this->quietStart = $quietHours?->start();
        $this->quietEnd = $quietHours?->end();
        $this->mutedTypes = $mutedTypes;
        $this->mutedCategories = $mutedCategories;
        $this->updatedAt = $now;
    }

    /**
     * Mute rules win over quiet hours; quiet hours postpone, they never drop a notification.
     *
     * @return array{decision: 'deliver'|'defer'|'suppress', until: ?\DateTimeImmutable, reason: ?string}
     */
    public function decide(string $type, string $category, string $urgency, \DateTimeImmutable $now): array
    {
        if (\in_array($type, $this->mutedTypes, true)) {
            return ['decision' => 'suppress', 'until' => null, 'reason' => \sprintf('User muted notifications of type "%s".', $type)];
        }
        if (\in_array($category, $this->mutedCategories, true)) {
            return ['decision' => 'suppress', 'until' => null, 'reason' => \sprintf('User muted %s notifications.', $category)];
        }

        $quietHours = $this->quietHours();
        if (null === $quietHours || self::BYPASSES_QUIET_HOURS === $urgency) {
            return ['decision' => 'deliver', 'until' => null, 'reason' => null];
        }

        $local = $now->setTimezone(new \DateTimeZone($this->timezone));
        if (!$quietHours->contains($local)) {
            return ['decision' => 'deliver', 'until' => null, 'reason' => null];
        }

        return [
            'decision' => 'defer',
            'until' => $quietHours->endAfter($local)->setTimezone(new \DateTimeZone('UTC')),
            'reason' => \sprintf('Quiet hours %s-%s (%s).', $quietHours->start(), $quietHours->end(), $this->timezone),
        ];
    }

    public function quietHours(): ?QuietHours
    {
        return null === $this->quietStart || null === $this->quietEnd ? null : QuietHours::between($this->quietStart, $this->quietEnd);
    }

    public function id(): PreferencesId
    {
        return $this->id;
    }

    public function clientAppId(): ClientAppId
    {
        return $this->clientAppId;
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function timezone(): string
    {
        return $this->timezone;
    }

    /** @return list<string> */
    public function mutedTypes(): array
    {
        return $this->mutedTypes;
    }

    /** @return list<string> */
    public function mutedCategories(): array
    {
        return $this->mutedCategories;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
