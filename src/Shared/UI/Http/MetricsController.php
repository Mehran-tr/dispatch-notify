<?php

declare(strict_types=1);

namespace App\Shared\UI\Http;

use App\Shared\Infrastructure\Metrics\QueueDepthCollector;
use Prometheus\CollectorRegistry;
use Prometheus\RenderTextFormat;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Prometheus scrape endpoint. Unauthenticated, so it answers only to internal networks
 * (METRICS_ALLOWED_IPS); in production, additionally keep it off the public ingress.
 */
#[AsController]
final readonly class MetricsController
{
    /** @param list<string> $allowedIps */
    public function __construct(
        private CollectorRegistry $registry,
        private QueueDepthCollector $queueDepth,
        #[Autowire(env: 'csv:METRICS_ALLOWED_IPS')]
        private array $allowedIps,
    ) {
    }

    #[Route('/metrics', name: 'metrics', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        if (!IpUtils::checkIp((string) $request->getClientIp(), $this->allowedIps)) {
            return new Response('Forbidden', Response::HTTP_FORBIDDEN);
        }

        $this->queueDepth->collect();

        return new Response(
            (new RenderTextFormat())->render($this->registry->getMetricFamilySamples()),
            Response::HTTP_OK,
            ['Content-Type' => RenderTextFormat::MIME_TYPE, 'Cache-Control' => 'no-store'],
        );
    }
}
