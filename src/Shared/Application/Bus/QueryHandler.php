<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Marker interface. Implementations expose a single __invoke(SomeQuery $query) method;
 * config/services.yaml registers them on the query bus.
 */
interface QueryHandler
{
}
