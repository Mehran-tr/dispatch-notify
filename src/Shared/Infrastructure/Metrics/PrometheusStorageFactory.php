<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Metrics;

use Prometheus\Storage\Adapter;
use Prometheus\Storage\Redis;

/** Builds the shared Redis storage from REDIS_URL (e.g. redis://redis:6379 or redis://:secret@host:6379/2). */
final class PrometheusStorageFactory
{
    public static function fromUrl(string $url): Adapter
    {
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['host'])) {
            throw new \InvalidArgumentException('REDIS_URL must look like redis://host:6379.');
        }

        $connection = new \Redis();
        $connection->connect($parts['host'], $parts['port'] ?? 6379, 0.5);
        if (isset($parts['pass'])) {
            $connection->auth(rawurldecode($parts['pass']));
        }
        $database = (int) ltrim($parts['path'] ?? '', '/');
        if ($database > 0) {
            $connection->select($database);
        }

        Redis::setPrefix('dispatch_metrics:');

        return Redis::fromExistingConnection($connection);
    }
}
