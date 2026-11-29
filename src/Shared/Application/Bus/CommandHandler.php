<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Marker interface. Implementations expose a single __invoke(SomeCommand $command) method;
 * config/services.yaml registers them on the command bus.
 */
interface CommandHandler
{
}
