<?php

declare(strict_types=1);

namespace App\Preference\Application\UpdatePreferences;

use App\Preference\Application\PreferencesView;
use App\Preference\Domain\PreferencesId;
use App\Preference\Domain\QuietHours;
use App\Preference\Domain\UserPreferences;
use App\Preference\Domain\UserPreferencesRepository;
use App\Shared\Application\Bus\CommandHandler;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\Exception\InvalidValue;
use App\Shared\Domain\UserId;
use Psr\Clock\ClockInterface;

/** Upsert: a user's preferences exist implicitly (defaults) until the client app first sets them. */
final readonly class UpdatePreferencesHandler implements CommandHandler
{
    public function __construct(
        private UserPreferencesRepository $preferences,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(UpdatePreferences $command): PreferencesView
    {
        $clientAppId = ClientAppId::fromString($command->clientAppId);
        $userId = UserId::fromString($command->userId);
        $now = $this->clock->now();

        if ((null === $command->quietHoursStart) !== (null === $command->quietHoursEnd)) {
            throw InvalidValue::because('Quiet hours need both a start and an end.');
        }
        $quietHours = null === $command->quietHoursStart || null === $command->quietHoursEnd
            ? null
            : QuietHours::between($command->quietHoursStart, $command->quietHoursEnd);

        $preferences = $this->preferences->ofUser($clientAppId, $userId)
            ?? UserPreferences::defaultsFor(PreferencesId::generate(), $clientAppId, $userId, $now);

        $preferences->update($command->timezone, $quietHours, $command->mutedTypes, $command->mutedCategories, $now);
        $this->preferences->save($preferences);

        return PreferencesView::of($preferences);
    }
}
