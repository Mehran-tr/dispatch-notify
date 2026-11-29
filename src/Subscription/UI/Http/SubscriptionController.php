<?php

declare(strict_types=1);

namespace App\Subscription\UI\Http;

use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Infrastructure\Security\ClientAppUser;
use App\Subscription\Application\ListUserSubscriptions\ListUserSubscriptions;
use App\Subscription\Application\RegisterSubscription\RegisterSubscription;
use App\Subscription\Application\RegisterSubscription\RegistrationResult;
use App\Subscription\Application\RevokeSubscription\RevokeSubscription;
use App\Subscription\UI\Http\Request\RegisterSubscriptionRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Thin adapter: HTTP in -> command/query -> HTTP out. No business logic lives here.
 * The tenant always comes from the authenticated API key, never from the request body.
 */
#[AsController]
#[Route('/v1', format: 'json')]
final readonly class SubscriptionController
{
    public function __construct(
        private CommandBus $commandBus,
        private QueryBus $queryBus,
    ) {
    }

    #[Route('/subscriptions', name: 'v1_subscriptions_register', methods: ['POST'])]
    public function register(
        #[CurrentUser]
        ClientAppUser $client,
        #[MapRequestPayload(acceptFormat: 'json')]
        RegisterSubscriptionRequest $request,
    ): JsonResponse {
        $result = $this->commandBus->dispatch(new RegisterSubscription(
            clientAppId: $client->clientAppId->toString(),
            userId: $request->userId,
            channel: $request->channel,
            address: $request->endpoint,
            keys: $request->keys,
            userAgent: $request->userAgent,
        ));
        \assert($result instanceof RegistrationResult);

        return new JsonResponse(
            ['id' => $result->subscriptionId, 'status' => 'active'],
            $result->created ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }

    #[Route('/subscriptions/{id}', name: 'v1_subscriptions_revoke', methods: ['DELETE'])]
    public function revoke(#[CurrentUser] ClientAppUser $client, string $id): Response
    {
        $this->commandBus->dispatch(new RevokeSubscription($client->clientAppId->toString(), $id));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/users/{userId}/subscriptions', name: 'v1_user_subscriptions_list', methods: ['GET'])]
    public function listForUser(#[CurrentUser] ClientAppUser $client, string $userId): JsonResponse
    {
        $views = $this->queryBus->ask(new ListUserSubscriptions($client->clientAppId->toString(), $userId));
        \assert(\is_array($views));

        return new JsonResponse(['data' => $views]);
    }
}
