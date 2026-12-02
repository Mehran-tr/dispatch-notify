<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Application\Metrics\Metric;
use App\Shared\Application\Metrics\Metrics;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * RED metrics per route (Rate, Errors, Duration). Recorded on kernel.terminate, i.e. after the
 * response was sent, so recording never adds latency to the request itself.
 * Labelled by route *name*, never by raw path, to keep label cardinality bounded.
 */
final readonly class HttpMetricsListener
{
    public function __construct(private Metrics $metrics)
    {
    }

    #[AsEventListener(event: KernelEvents::TERMINATE)]
    public function __invoke(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        $route = \is_string($route) ? $route : 'unmatched';
        if ('metrics' === $route) {
            return;
        }

        $started = $request->server->get('REQUEST_TIME_FLOAT');
        $seconds = is_numeric($started) ? max(0.0, microtime(true) - (float) $started) : 0.0;

        $this->metrics->increment(Metric::HTTP_REQUESTS, [
            'route' => $route,
            'method' => $request->getMethod(),
            'status' => (string) $event->getResponse()->getStatusCode(),
        ]);
        $this->metrics->observe(Metric::HTTP_REQUEST_SECONDS, $seconds, ['route' => $route]);
    }
}
