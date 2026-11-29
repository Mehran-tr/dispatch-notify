<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Identifies the tenant: the application (e.g. "acme-delivery") that calls this service.
 * Lives in Shared because every module scopes its data by it.
 */
final class ClientAppId extends AbstractUuid
{
}
