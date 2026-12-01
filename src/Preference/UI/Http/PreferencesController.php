<?php

declare(strict_types=1);

namespace App\Preference\UI\Http;

use App\Preference\Application\GetPreferences\GetPreferences;
use App\Preference\Application\PreferencesView;
use App\Preference\Application\UpdatePreferences\UpdatePreferences;
use App\Preference\UI\Http\Request\UpdatePreferencesRequest;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Infrastructure\Security\ClientAppUser;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[AsController]
#[Route('/v1/users/{userId}/preferences', format: 'json')]
final readonly class PreferencesController
{
    public function __construct(
        private CommandBus $commandBus,
        private QueryBus $queryBus,
    ) {
    }

    #[Route('', name: 'v1_preferences_get', methods: ['GET'])]
    public function get(#[CurrentUser] ClientAppUser $client, string $userId): JsonResponse
    {
        $view = $this->queryBus->ask(new GetPreferences($client->clientAppId->toString(), $userId));
        \assert($view instanceof PreferencesView);

        return new JsonResponse($view);
    }

    /** PUT replaces the whole document: omitted fields go back to their defaults. */
    #[Route('', name: 'v1_preferences_put', methods: ['PUT'])]
    public function put(
        #[CurrentUser]
        ClientAppUser $client,
        string $userId,
        #[MapRequestPayload(acceptFormat: 'json')]
        UpdatePreferencesRequest $request,
    ): JsonResponse {
        $view = $this->commandBus->dispatch(new UpdatePreferences(
            clientAppId: $client->clientAppId->toString(),
            userId: $userId,
            timezone: $request->timezone,
            quietHoursStart: $request->quietHours['start'] ?? null,
            quietHoursEnd: $request->quietHours['end'] ?? null,
            mutedTypes: $request->mutedTypes,
            mutedCategories: $request->mutedCategories,
        ));
        \assert($view instanceof PreferencesView);

        return new JsonResponse($view);
    }
}
