<?php

declare(strict_types=1);

namespace App\Preference\Application\GetPreferences;

use App\Preference\Application\PreferencesView;
use App\Preference\Domain\UserPreferencesRepository;
use App\Shared\Application\Bus\QueryHandler;
use App\Shared\Domain\ClientAppId;
use App\Shared\Domain\UserId;

final readonly class GetPreferencesHandler implements QueryHandler
{
    public function __construct(private UserPreferencesRepository $preferences)
    {
    }

    public function __invoke(GetPreferences $query): PreferencesView
    {
        $userId = UserId::fromString($query->userId);
        $preferences = $this->preferences->ofUser(ClientAppId::fromString($query->clientAppId), $userId);

        return null === $preferences ? PreferencesView::defaults($userId->toString()) : PreferencesView::of($preferences);
    }
}
