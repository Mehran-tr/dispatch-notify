<?php

declare(strict_types=1);

namespace App\Shared\Application\Metrics;

/** For contexts where metrics are irrelevant (e.g. one-off console runs, some tests). */
final class NullMetrics implements Metrics
{
    public function increment(string $metric, array $labels = [], int $by = 1): void
    {
    }

    public function observe(string $metric, float $value, array $labels = []): void
    {
    }
}
