<?php

declare(strict_types=1);

namespace App\Shared\Application\Metrics;

/**
 * Outbound port for operational metrics. Application code records *what happened*; the adapter
 * decides the backend (Prometheus today). Implementations must never throw into business code:
 * losing a data point is acceptable, failing a delivery because of it is not.
 */
interface Metrics
{
    /** @param array<string, string> $labels */
    public function increment(string $metric, array $labels = [], int $by = 1): void;

    /** @param array<string, string> $labels */
    public function observe(string $metric, float $value, array $labels = []): void;
}
