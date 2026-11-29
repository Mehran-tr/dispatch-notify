<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\ClientAppId;

/** @extends AbstractUuidType<ClientAppId> */
final class ClientAppIdType extends AbstractUuidType
{
    protected function valueObjectClass(): string
    {
        return ClientAppId::class;
    }
}
