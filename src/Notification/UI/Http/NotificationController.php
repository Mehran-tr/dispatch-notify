<?php

declare(strict_types=1);

namespace App\Notification\UI\Http;

use App\Notification\Application\CancelNotification\CancelNotification;
use App\Notification\Application\GetNotification\GetNotification;
use App\Notification\Application\GetNotification\NotificationDetails;
use App\Notification\Application\SendNotification\AcceptedNotification;
use App\Notification\Application\SendNotification\SendNotification;
use App\Notification\UI\Http\Request\SendNotificationRequest;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Infrastructure\Security\ClientAppUser;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[AsController]
#[Route('/v1/notifications', format: 'json')]
final readonly class NotificationController
{
    public const string IDEMPOTENCY_HEADER = 'Idempotency-Key';

    public function __construct(
        private CommandBus $commandBus,
        private QueryBus $queryBus,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * 202 Accepted: the notification is stored and queued; delivery happens asynchronously.
     * Poll GET /v1/notifications/{id} (the Location header) for per-device outcomes.
     */
    #[Route('', name: 'v1_notifications_send', methods: ['POST'])]
    public function send(
        #[CurrentUser]
        ClientAppUser $client,
        #[MapRequestPayload(acceptFormat: 'json')]
        SendNotificationRequest $payload,
        Request $request,
    ): JsonResponse {
        $accepted = $this->commandBus->dispatch(new SendNotification(
            clientAppId: $client->clientAppId->toString(),
            userId: $payload->userId,
            type: $payload->type,
            title: $payload->title,
            body: $payload->body,
            url: $payload->url,
            tag: $payload->tag,
            data: $payload->data,
            ttlSeconds: $payload->ttl,
            urgency: $payload->urgency,
            idempotencyKey: $request->headers->get(self::IDEMPOTENCY_HEADER),
            category: $payload->category,
            sendAt: $payload->sendAt,
        ));
        \assert($accepted instanceof AcceptedNotification);

        $headers = ['Location' => $this->urls->generate('v1_notifications_get', ['id' => $accepted->notificationId])];
        if ($accepted->replayed) {
            $headers['Idempotent-Replayed'] = 'true';
        }

        return new JsonResponse(['id' => $accepted->notificationId, 'status' => 'accepted'], Response::HTTP_ACCEPTED, $headers);
    }

    #[Route('/{id}', name: 'v1_notifications_get', methods: ['GET'])]
    public function get(#[CurrentUser] ClientAppUser $client, string $id): JsonResponse
    {
        $details = $this->queryBus->ask(new GetNotification($client->clientAppId->toString(), $id));
        \assert($details instanceof NotificationDetails);

        return new JsonResponse($details);
    }

    /** Withdraws a notification that has not gone out yet (scheduled or deferred). 409 once dispatched. */
    #[Route('/{id}', name: 'v1_notifications_cancel', methods: ['DELETE'])]
    public function cancel(#[CurrentUser] ClientAppUser $client, string $id): Response
    {
        $this->commandBus->dispatch(new CancelNotification($client->clientAppId->toString(), $id));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
