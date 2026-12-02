<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Metrics\Metrics;

final class SpyMetrics implements Metrics
{
    /** @var array<string, int> "metric{label=value,...}" => total */
    public array $counters = [];

    /** @var array<string, list<float>> metric => observed values */
    public array $observations = [];

    public function increment(string $metric, array $labels = [], int $by = 1): void
    {
        $key = self::key($metric, $labels);
        $this->counters[$key] = ($this->counters[$key] ?? 0) + $by;
    }

    public function observe(string $metric, float $value, array $labels = []): void
    {
        $this->observations[$metric][] = $value;
    }

    /** @param array<string, string> $labels */
    public function count(string $metric, array $labels = []): int
    {
        return $this->counters[self::key($metric, $labels)] ?? 0;
    }

    /** @param array<string, string> $labels */
    private static function key(string $metric, array $labels): string
    {
        ksort($labels);

        return $metric.json_encode($labels, \JSON_THROW_ON_ERROR);
    }
}
