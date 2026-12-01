<?php

declare(strict_types=1);

namespace App\ClientApp\UI\Http;

use App\Shared\Application\Contract\VapidKeyProvider;
use App\Shared\Infrastructure\Security\ClientAppUser;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The browser needs the app's VAPID *public* key as applicationServerKey when subscribing.
 * Serving it from here means a key rotation never requires redeploying the client.
 */
#[AsController]
final readonly class WebPushKeyController
{
    public function __construct(private VapidKeyProvider $vapidKeys)
    {
    }

    #[Route('/v1/web-push/public-key', name: 'v1_web_push_public_key', methods: ['GET'], format: 'json')]
    public function __invoke(#[CurrentUser] ClientAppUser $client): JsonResponse
    {
        $keys = $this->vapidKeys->forClientApp($client->clientAppId);
        if (null === $keys) {
            return new JsonResponse(
                ['type' => 'about:blank', 'title' => 'Not configured', 'status' => 404, 'detail' => 'No VAPID key is configured for this client app.'],
                Response::HTTP_NOT_FOUND,
                ['Content-Type' => 'application/problem+json'],
            );
        }

        return new JsonResponse(['publicKey' => $keys->publicKey], headers: ['Cache-Control' => 'private, max-age=3600']);
    }
}
