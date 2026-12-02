<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Application\Metrics\Metric;
use App\Shared\Infrastructure\Metrics\PrometheusMetrics;
use PHPUnit\Framework\TestCase;
use Prometheus\CollectorRegistry;
use Prometheus\RenderTextFormat;
use Prometheus\Storage\InMemory;
use Psr\Log\NullLogger;

final class PrometheusMetricsTest extends TestCase
{
    private CollectorRegistry $registry;
    private PrometheusMetrics $metrics;

    protected function setUp(): void
    {
        $this->registry = new CollectorRegistry(new InMemory(), false);
        $this->metrics = new PrometheusMetrics($this->registry, new NullLogger());
    }

    public function testCountersAreExposedWithTheNamespaceAndOrderedLabels(): void
    {
        $this->metrics->increment(Metric::DELIVERIES, ['outcome' => 'sent', 'channel' => 'web_push'], 3);

        self::assertStringContainsString('dispatch_deliveries_total{channel="web_push",outcome="sent"} 3', $this->render());
    }

    public function testHistogramsUseTheirDeclaredBuckets(): void
    {
        $this->metrics->observe(Metric::DELIVERY_BATCH_SIZE, 37);

        self::assertStringContainsString('dispatch_delivery_batch_size_bucket{le="50"} 1', $this->render());
    }

    public function testMissingLabelsBecomeNoneInsteadOfFailing(): void
    {
        $this->metrics->increment(Metric::FANOUT_DECISIONS);

        self::assertStringContainsString('dispatch_fanout_decisions_total{decision="none"} 1', $this->render());
    }

    public function testUnknownMetricIsAProgrammingError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->metrics->increment('made_up_total');
    }

    public function testWrongMetricTypeIsAProgrammingError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->metrics->observe(Metric::DELIVERIES, 1.0);
    }

    private function render(): string
    {
        return (new RenderTextFormat())->render($this->registry->getMetricFamilySamples());
    }
}
