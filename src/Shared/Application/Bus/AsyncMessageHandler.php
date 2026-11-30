<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus;

/**
 * Marker interface for handlers of messages consumed by workers. They manage their own
 * transaction boundaries (see TransactionManager) because they may call external services.
 */
interface AsyncMessageHandler
{
}
