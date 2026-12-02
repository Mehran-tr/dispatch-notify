<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Metrics;

use App\Shared\Application\Metrics\Metric;
use App\Shared\Application\Metrics\Metrics;
use Prometheus\CollectorRegistry;
use Psr\Log\LoggerInterface;

/**
 * Prometheus adapter. Storage is Redis (config/services.yaml), so the API nodes and every
 * worker write into one shared set of series, and a single scrape of /metrics sees them all.
 */
final readonly class PrometheusMetrics implements Metrics
{
    public const string NAMESPACE = 'dispatch';

    private const array LATENCY_BUCKETS = [0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, 10.0];

    /** @var array<string, array{type: 'counter'|'histogram', help: string, labels: list<string>, buckets?: list<float>}> */
    public const array DEFINITIONS = [
        Metric::NOTIFICATIONS_ACCEPTED => ['type' => 'counter', 'help' => 'Notifications accepted by the API', 'labels' => ['category']],
        Metric::FANOUT_DECISIONS => ['type' => 'counter', 'help' => 'Fan-out decisions (dispatched, deferred, suppressed)', 'labels' => ['decision']],
        Metric::DISPATCH_LAG => ['type' => 'histogram', 'help' => 'Seconds from "may go out" to fan-out', 'labels' => ['category'], 'buckets' => [0.05, 0.1, 0.25, 0.5, 1.0, 2.0, 5.0, 10.0, 30.0, 60.0, 300.0]],
        Metric::DELIVERIES => ['type' => 'counter', 'help' => 'Delivery attempts by outcome', 'labels' => ['channel', 'outcome']],
        Metric::PROVIDER_BATCH_SECONDS => ['type' => 'histogram', 'help' => 'Wall time of one concurrent provider batch', 'labels' => ['channel'], 'buckets' => self::LATENCY_BUCKETS],
        Metric::DELIVERY_BATCH_SIZE => ['type' => 'histogram', 'help' => 'Messages handled per delivery batch', 'labels' => [], 'buckets' => [1.0, 2.0, 5.0, 10.0, 25.0, 50.0, 100.0]],
        Metric::DEVICES_EXPIRED => ['type' => 'counter', 'help' => 'Devices expired after the push service reported them gone', 'labels' => []],
        Metric::DELIVERIES_RECOVERED => ['type' => 'counter', 'help' => 'Stuck deliveries recovered by the reaper', 'labels' => ['kind']],
        Metric::HTTP_REQUESTS => ['type' => 'counter', 'help' => 'HTTP requests', 'labels' => ['route', 'method', 'status']],
        Metric::HTTP_REQUEST_SECONDS => ['type' => 'histogram', 'help' => 'HTTP request duration', 'labels' => ['route'], 'buckets' => self::LATENCY_BUCKETS],
    ];

    public function __construct(
        private CollectorRegistry $registry,
        private LoggerInterface $logger,
    ) {
    }

    public function increment(string $metric, array $labels = [], int $by = 1): void
    {
        $this->safely($metric, function () use ($metric, $labels, $by): void {
            $definition = self::definition($metric, 'counter');
            $this->registry
                ->getOrRegisterCounter(self::NAMESPACE, $metric, $definition['help'], $definition['labels'])
                ->incBy($by, self::values($definition['labels'], $labels));
        });
    }

    public function observe(string $metric, float $value, array $labels = []): void
    {
        $this->safely($metric, function () use ($metric, $labels, $value): void {
            $definition = self::definition($metric, 'histogram');
            $this->registry
                ->getOrRegisterHistogram(self::NAMESPACE, $metric, $definition['help'], $definition['labels'], $definition['buckets'] ?? self::LATENCY_BUCKETS)
                ->observe($value, self::values($definition['labels'], $labels));
        });
    }

    /** @return array{type: 'counter'|'histogram', help: string, labels: list<string>, buckets?: list<float>} */
    private static function definition(string $metric, string $type): array
    {
        $definition = self::DEFINITIONS[$metric] ?? throw new \InvalidArgumentException(\sprintf('Unknown metric "%s".', $metric));
        if ($type !== $definition['type']) {
            throw new \InvalidArgumentException(\sprintf('Metric "%s" is a %s.', $metric, $definition['type']));
        }

        return $definition;
    }

    /**
     * @param list<string>          $names
     * @param array<string, string> $labels
     *
     * @return list<string>
     */
    private static function values(array $names, array $labels): array
    {
        return array_map(static fn (string $name): string => $labels[$name] ?? 'none', $names);
    }

    /** Metrics are best-effort: a Redis hiccup must never fail a request or a delivery. */
    private function safely(string $metric, \Closure $record): void
    {
        try {
            $record();
        } catch (\InvalidArgumentException $e) {
            throw $e; // programming error: unknown metric or wrong type
        } catch (\Throwable $e) {
            $this->logger->warning('Metric not recorded', ['metric' => $metric, 'exception' => $e]);
        }
    }
}
