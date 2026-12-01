<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Security\ClientAppUser;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Per-client-app API budget (sliding window in Redis, shared by every API node).
 * Protects the service and, through it, the push providers' rate limits, from one noisy tenant.
 *
 * Runs after the firewall (priority 8), so the tenant is known. Every /v1 response carries
 * RateLimit headers so well-behaved clients can pace themselves before hitting 429.
 */
final readonly class ClientAppRateLimitListener
{
    private const string ATTRIBUTE = '_client_app_rate_limit';

    public function __construct(
        private RateLimiterFactoryInterface $apiPerClientAppLimiter,
        private TokenStorageInterface $tokens,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 4)]
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !str_starts_with($event->getRequest()->getPathInfo(), '/v1/')) {
            return;
        }

        $user = $this->tokens->getToken()?->getUser();
        if (!$user instanceof ClientAppUser) {
            return;
        }

        $limit = $this->apiPerClientAppLimiter->create($user->clientAppId->toString())->consume();
        $event->getRequest()->attributes->set(self::ATTRIBUTE, $limit);

        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            $event->setResponse(new JsonResponse(
                ['type' => 'about:blank', 'title' => 'Too Many Requests', 'status' => 429, 'detail' => \sprintf('API rate limit exceeded; retry in %d s.', $retryAfter)],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Content-Type' => 'application/problem+json', 'Retry-After' => (string) $retryAfter],
            ));
        }
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onResponse(ResponseEvent $event): void
    {
        $limit = $event->getRequest()->attributes->get(self::ATTRIBUTE);
        if (!$limit instanceof RateLimit) {
            return;
        }

        $event->getResponse()->headers->add([
            'X-RateLimit-Limit' => (string) $limit->getLimit(),
            'X-RateLimit-Remaining' => (string) $limit->getRemainingTokens(),
            'X-RateLimit-Reset' => (string) $limit->getRetryAfter()->getTimestamp(),
        ]);
    }
}
